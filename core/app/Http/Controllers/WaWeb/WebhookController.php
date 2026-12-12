<?php

namespace App\Http\Controllers\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAutoReply;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WaWeb\WaWebQaReply;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\AiBotResponder;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\MessageParser;
use App\Services\WaWeb\TemplatePayloadBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function handle(Request $request)
    {
        $expectedSecret = (string) config('wa_web.webhook_secret');
        if ($expectedSecret !== '' && $request->header('x-webhook-secret') !== $expectedSecret) {
            return response()->json(['success' => false, 'message' => 'Unauthorized webhook secret'], 401);
        }

        $sessionId = $request->input('sessionId');
        $event     = $request->input('event');
        $data      = $request->input('data', []);

        if (!$sessionId || !$event) {
            return response()->json(['success' => true]);
        }

        $device = WaDevice::where('session_id', $sessionId)->first();
        if (!$device) {
            return response()->json(['success' => true]);
        }

        match ($event) {
            'QRCODE_UPDATED'          => $this->handleQrUpdated($device, $data),
            'CONNECTION_UPDATE'       => $this->handleConnectionUpdate($device, $data),
            'MESSAGING_HISTORY_SET'   => $this->handleHistorySet($device),
            'MESSAGES_UPSERT'         => $this->handleMessagesUpsert($device, $data),
            'MESSAGES_UPDATE'         => $this->handleMessagesUpdate($device, $data),
            'MESSAGES_RECEIPT_UPDATE' => $this->handleReceiptUpdate($device, $data),
            'CONTACTS_UPSERT',
            'CONTACTS_UPDATE'         => $this->handleContactsSync($device, $data),
            'GROUPS_UPSERT',
            'GROUPS_UPDATE'           => $this->handleGroupsSync($device, $data),
            default                   => null,
        };

        return response()->json(['success' => true]);
    }

    private function handleQrUpdated(WaDevice $device, array $data): void
    {
        $qr = $data['qr'] ?? null;
        if (!empty($qr) && is_string($qr) && str_starts_with($qr, 'data:image/')) {
            if ($device->status !== 'authenticated') {
                $device->status = 'connecting';
            }
            $device->qr_code = $qr;
            $device->save();
        }
    }

    private function handleConnectionUpdate(WaDevice $device, array $data): void
    {
        $connection = $data['connection'] ?? null;

        if ($connection === 'open') {
            $userInfo = $data['user'] ?? [];
            $rawId    = $userInfo['id'] ?? '';
            $phone    = preg_replace('/[:@].*$/', '', $rawId);

            $device->status            = 'authenticated';
            $device->qr_code           = null;
            $device->pairing_code      = null;
            $device->phone_number      = $phone ?: $device->phone_number;
            $device->push_name         = $userInfo['name'] ?? $device->push_name;
            $device->last_connected_at = now();

            try {
                $profile = (new BaileysClient())->getMyProfile($device->session_id);
                if (!empty($profile['image'])) {
                    $device->profile_picture_url = $profile['image'];
                }
            } catch (\Throwable $e) {
            }

            $device->save();
            return;
        }

        if ($connection === 'close') {
            $willReconnect = (bool) ($data['willReconnect'] ?? false);
            $loggedOut     = (bool) ($data['loggedOut'] ?? false);

            if ($willReconnect && !$loggedOut) {
                $device->status = 'connecting';
                $device->save();
                return;
            }

            $device->status  = 'disconnected';
            $device->qr_code = null;
            $device->save();
        } elseif ($connection === 'connecting') {
            $device->status = 'connecting';
            $device->save();
        }
    }

    private function handleHistorySet(WaDevice $device): void
    {
        // Respect explicit user preference: do NOT dump historical chats upon scan unless enabled
        if (!$device->auto_sync_enabled) {
            return;
        }

        try {
            MessageParser::syncDeviceChats(
                $device,
                (int) ($device->sync_chats_limit ?: 5),
                (bool) $device->sync_download_messages,
                (int) ($device->sync_messages_limit ?: 10)
            );
        } catch (\Throwable $e) {
            Log::warning("WA Web auto-sync failed for {$device->session_id}: " . $e->getMessage());
        }
    }

    private function handleMessagesUpsert(WaDevice $device, array $data): void
    {
        $messages = $data['messages'] ?? [];
        $type     = $data['type'] ?? 'notify';

        if (!is_array($messages) || empty($messages)) {
            return;
        }

        // Skip history-sync bulk dumps ('append') unless auto_sync_enabled is explicitly enabled
        if ($type === 'append' && !$device->auto_sync_enabled) {
            return;
        }

        foreach ($messages as $msg) {
            if (!is_array($msg) || empty($msg['message'])) {
                continue;
            }

            $key       = $msg['key'] ?? [];
            $rawRemote = $key['remoteJid'] ?? null;
            $altRemote = $key['remoteJidAlt'] ?? ($key['participantAlt'] ?? null);
            $remoteJid = MessageParser::normalizeJid($rawRemote, $device->session_id, $altRemote);

            if (!$remoteJid) {
                continue;
            }

            // Skip if message content is internal protocol/stub/empty packet
            $extracted = MessageParser::extractContent($msg['message']);
            if ($extracted['type'] === '__skip__') {
                continue;
            }

            // Skip self/own empty system echoes; do NOT drop real incoming or outgoing @lid messages when pushName is absent
            $myPhone = $device->phone_number ? preg_replace('/\D/', '', $device->phone_number) : '';
            $bare    = explode('@', $remoteJid)[0];
            if ($myPhone !== '' && $bare === $myPhone && ($extracted['type'] === 'text' && trim((string) $extracted['body']) === '')) {
                continue;
            }

            $msg['key']['remoteJid'] = $remoteJid;
            $msg['key']['chatId']    = $key['chatId'] ?? $rawRemote;

            $isGroup = str_ends_with($remoteJid, '@g.us');
            $phone   = $isGroup ? preg_replace('/@g\.us$/', '', $remoteJid) : (str_contains($remoteJid, '@lid') ? '' : explode('@', $remoteJid)[0]);
            $fromMe  = (bool) ($key['fromMe'] ?? false);

            $chat = WaWebChat::firstOrNew(['wa_device_id' => $device->id, 'jid' => $remoteJid]);
            $chat->user_id      = $device->user_id;
            $chat->phone_number = $phone !== '' ? $phone : ($chat->phone_number ?? '');
            $chat->is_group     = $isGroup;

            if (!$isGroup && !$fromMe && !empty($msg['pushName']) && MessageParser::isPlaceholderName($chat->name)) {
                $chat->name = $msg['pushName'];
            }
            if (empty($chat->name) || ($chat->name !== '' && MessageParser::isPlaceholderName($chat->name) && !str_contains($remoteJid, '@lid')) || ($isGroup && $chat->name === 'WhatsApp Group')) {
                if ($isGroup) {
                    try {
                        $meta       = (new BaileysClient())->getGroupMetadata($device->session_id, $remoteJid);
                        $chat->name = $meta['subject'] ?? 'WhatsApp Group';
                    } catch (\Throwable $e) {
                        $chat->name = 'WhatsApp Group';
                    }
                } else {
                    $chat->name = MessageParser::formatPhoneDisplay($remoteJid, $chat->phone_number);
                }
            } elseif (empty($chat->name) || $chat->name === 'Hidden Number') {
                $chat->name = MessageParser::formatPhoneDisplay($remoteJid, $chat->phone_number);
            }
            if (empty($chat->profile_picture_url)) {
                try {
                    $chat->profile_picture_url = (new BaileysClient())->getProfilePicture($device->session_id, $remoteJid, $isGroup);
                } catch (\Throwable $e) {
                }
            }
            $chat->save();

            $savedMsg = MessageParser::persistBaileysMessage($device, $chat, $msg, true);
            if (!$savedMsg) {
                continue;
            }

            if (!$chat->last_message_at || ($savedMsg->sent_at && $savedMsg->sent_at->gte($chat->last_message_at)) || empty($chat->last_message_text)) {
                $chat->last_message_text = MessageParser::previewText($savedMsg->type, $savedMsg->body, $savedMsg->file_name);
                $chat->last_message_type = $savedMsg->type;
                if ($savedMsg->sent_at && (!$chat->last_message_at || $savedMsg->sent_at->gt($chat->last_message_at))) {
                    $chat->last_message_at = $savedMsg->sent_at;
                }
            }
            if (!$fromMe) {
                $chat->unread_count = ($chat->unread_count ?? 0) + 1;
            }
            $chat->save();

            if (!$fromMe && !$isGroup && $savedMsg->body) {
                $matchedRule = $this->processAutoReply($device, $chat, $remoteJid, $savedMsg->body);
                if (!$matchedRule) {
                    $matchedQa = $this->processQaDataset($device, $chat, $remoteJid, $savedMsg->body);
                    if (!$matchedQa) {
                        $this->processAiBotReply($device, $chat, $remoteJid, $savedMsg);
                    }
                }
            }
        }
    }

    private function handleMessagesUpdate(WaDevice $device, array $updates): void
    {
        if (!is_array($updates)) {
            return;
        }

        foreach ($updates as $item) {
            $msgId  = $item['key']['id'] ?? null;
            $status = $item['update']['status'] ?? null;
            if (!$msgId || $status === null) {
                continue;
            }

            $mapped = MessageParser::mapBaileysStatus($status);
            if ($mapped) {
                MessageParser::updateStatusForward($device->id, $msgId, $mapped);
            }
        }
    }

    private function handleReceiptUpdate(WaDevice $device, array $receipts): void
    {
        if (!is_array($receipts)) {
            return;
        }

        foreach ($receipts as $item) {
            $msgId = $item['key']['id'] ?? null;
            if (!$msgId) {
                continue;
            }

            $receipt = $item['receipt'] ?? [];
            $type    = $receipt['type'] ?? null;

            if ($type === 'read' || !empty($receipt['readTimestamp']) || !empty($receipt['playedTimestamp'])) {
                MessageParser::updateStatusForward($device->id, $msgId, 'read');
            } elseif ($type === 'delivery' || !empty($receipt['userJid']) || !empty($receipt['receiptTimestamp'])) {
                MessageParser::updateStatusForward($device->id, $msgId, 'delivered');
            }
        }
    }

    private function handleContactsSync(WaDevice $device, array $contacts): void
    {
        $list = isset($contacts['contacts']) ? $contacts['contacts'] : $contacts;
        if (!is_array($list)) {
            return;
        }

        foreach ($list as $c) {
            $lid  = $c['lid'] ?? (str_contains((string) ($c['id'] ?? ''), '@lid') ? $c['id'] : null);
            $jid  = MessageParser::normalizeJid($c['id'] ?? null, $device->session_id, $c['phoneNumber'] ?? null);
            $name = $c['name'] ?? $c['notify'] ?? $c['verifiedName'] ?? null;
            if ($jid && ($name || $lid)) {
                $targets = array_values(array_unique(array_filter([$jid, $lid])));
                $chats   = WaWebChat::where('wa_device_id', $device->id)->whereIn('jid', $targets)->get();
                foreach ($chats as $chat) {
                    $dirty = false;
                    if (str_contains($chat->jid, '@lid') && str_ends_with($jid, '@s.whatsapp.net')) {
                        $existsPn = WaWebChat::where('wa_device_id', $device->id)->where('jid', $jid)->first();
                        if (!$existsPn) {
                            $chat->jid          = $jid;
                            $chat->phone_number = explode('@', $jid)[0];
                            $dirty              = true;
                        }
                    }
                    if ($name && MessageParser::isPlaceholderName($chat->name)) {
                        $chat->name = $name;
                        $dirty      = true;
                    }
                    if ($dirty) {
                        $chat->save();
                    }
                }
            }
        }
    }

    private function handleGroupsSync(WaDevice $device, array $groups): void
    {
        if (!is_array($groups)) {
            return;
        }
        $list = isset($groups[0]) ? $groups : [$groups];

        foreach ($list as $g) {
            $gid     = $g['id'] ?? null;
            $subject = $g['subject'] ?? $g['name'] ?? null;
            if ($gid && $subject) {
                WaWebChat::where('wa_device_id', $device->id)
                    ->where('jid', $gid)
                    ->update(['name' => $subject]);
            }
        }
    }

    private function processAutoReply(WaDevice $device, WaWebChat $chat, string $remoteJid, string $incomingText): bool
    {
        $rules = WaWebAutoReply::where('user_id', $device->user_id)
            ->where('is_active', true)
            ->where(function ($q) use ($device) {
                $q->where('wa_device_id', $device->id)->orWhereNull('wa_device_id');
            })
            ->with('template')
            ->get();

        $normalized = mb_strtolower(trim($incomingText));
        $vars       = [
            'name'  => $chat->name ?: ($chat->phone_number ?: 'there'),
            'phone' => (string) ($chat->phone_number ?: ''),
        ];

        foreach ($rules as $rule) {
            $keywords = $rule->resolvedKeywords();
            $matched  = false;

            foreach ($keywords as $rawKeyword) {
                $keyword = mb_strtolower($rawKeyword);
                if ($keyword === '') {
                    continue;
                }
                if ($rule->match_type === 'exact' ? $normalized === $keyword : str_contains($normalized, $keyword)) {
                    $matched = true;
                    break;
                }
            }

            if (!$matched) {
                continue;
            }

            try {
                $msgType   = $rule->message_type ?: 'text';
                $mediaPath = $rule->media_path;
                $bodyText  = TemplatePayloadBuilder::replaceShortcodes((string) $rule->reply_text, $vars);

                if ($msgType === 'template' && $rule->template) {
                    $payload   = TemplatePayloadBuilder::fromTemplate($rule->template, $vars);
                    $msgType   = $rule->template->type;
                    $mediaPath = $rule->template->media_path;
                    $bodyText  = TemplatePayloadBuilder::replaceShortcodes((string) $rule->template->body, $vars);
                } elseif (!empty($rule->meta) && in_array($msgType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
                    $payload   = TemplatePayloadBuilder::buildBaileysPayload($msgType, $rule->meta, $vars);
                    $mediaPath = $rule->meta['media_path'] ?? $mediaPath;
                } else {
                    $mediaTarget = MediaStorage::resolveTarget($mediaPath);
                    $msgType     = $mediaTarget ? MediaStorage::detectTypeFromMime(is_file($mediaTarget) ? (@mime_content_type($mediaTarget) ?: 'image/jpeg') : 'image/jpeg') : 'text';
                    $payload     = BaileysClient::formatMessagePayload($msgType, $bodyText, $mediaTarget);
                }

                $sent = (new BaileysClient())->sendMessage($device->session_id, $remoteJid, $payload, $chat->is_group);

                WaWebMessage::create([
                    'wa_device_id'        => $device->id,
                    'wa_web_chat_id'      => $chat->id,
                    'whatsapp_message_id' => $sent['message']['key']['id'] ?? null,
                    'direction'           => 'out',
                    'type'                => $msgType,
                    'body'                => $bodyText,
                    'media_path'          => $mediaPath,
                    'status'              => 'sent',
                    'sent_at'             => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('WA Web auto-reply failed: ' . $e->getMessage());
            }
            return true;
        }

        return false;
    }

    private function processQaDataset(WaDevice $device, WaWebChat $chat, string $remoteJid, string $incomingText): bool
    {
        $entries = WaWebQaReply::where('user_id', $device->user_id)
            ->where('is_active', true)
            ->where(function ($q) use ($device) {
                $q->where('wa_device_id', $device->id)->orWhereNull('wa_device_id');
            })
            ->with('template')
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        if ($entries->isEmpty()) {
            return false;
        }

        $normalized = mb_strtolower(trim($incomingText));
        $vars       = [
            'name'  => $chat->name ?: ($chat->phone_number ?: 'there'),
            'phone' => (string) ($chat->phone_number ?: ''),
        ];

        foreach ($entries as $qa) {
            $q = mb_strtolower(trim((string) $qa->question));
            if ($q === '') {
                continue;
            }

            $matched = $qa->match_type === 'exact' ? $normalized === $q : str_contains($normalized, $q);
            if (!$matched) {
                continue;
            }

            try {
                if ($qa->message_type === 'template' && $qa->template) {
                    $payload   = TemplatePayloadBuilder::fromTemplate($qa->template, $vars);
                    $msgType   = $qa->template->type;
                    $bodyText  = TemplatePayloadBuilder::replaceShortcodes((string) $qa->template->body, $vars);
                    $mediaPath = $qa->template->media_path;
                } else {
                    $msgType   = 'text';
                    $bodyText  = TemplatePayloadBuilder::replaceShortcodes((string) $qa->answer_text, $vars);
                    $mediaPath = null;
                    $payload   = BaileysClient::formatMessagePayload('text', $bodyText);
                }

                $sent = (new BaileysClient())->sendMessage($device->session_id, $remoteJid, $payload, $chat->is_group);

                WaWebMessage::create([
                    'wa_device_id'        => $device->id,
                    'wa_web_chat_id'      => $chat->id,
                    'whatsapp_message_id' => $sent['message']['key']['id'] ?? null,
                    'direction'           => 'out',
                    'type'                => $msgType,
                    'body'                => $bodyText,
                    'media_path'          => $mediaPath,
                    'status'              => 'sent',
                    'sent_at'             => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('WA Web Q&A dataset reply failed: ' . $e->getMessage());
            }

            return true;
        }

        return false;
    }

    private function processAiBotReply(WaDevice $device, WaWebChat $chat, string $remoteJid, WaWebMessage $savedMsg): void
    {
        if ($chat->ai_paused) {
            return;
        }

        $user = User::find($device->user_id);
        if (!$user || !$user->wa_web_available) {
            return;
        }

        $responder = new AiBotResponder();
        $bot       = $responder->resolveBotForDevice($user, $device->id, (string) $savedMsg->body, $chat->ai_bot_id);
        if (!$bot) {
            return;
        }

        $history    = $responder->loadWaWebHistory($chat, $bot->context_memory_limit, $savedMsg->id);
        $aiResponse = $responder->replyWithBot($bot, (string) $savedMsg->body, $history);

        $chatDirty = false;
        if ((int) $chat->ai_bot_id !== (int) $bot->id) {
            $chat->ai_bot_id = $bot->id;
            $chatDirty       = true;
        }
        if (!empty($aiResponse['handoff'])) {
            $chat->ai_paused = true;
            $chatDirty       = true;
        }

        $replyText = trim((string) ($aiResponse['response'] ?? ''));
        if ($replyText === '') {
            if ($chatDirty) {
                $chat->save();
            }
            return;
        }

        try {
            $sent = (new BaileysClient())->sendMessage($device->session_id, $remoteJid, ['text' => $replyText], false);

            WaWebMessage::create([
                'wa_device_id'        => $device->id,
                'wa_web_chat_id'      => $chat->id,
                'whatsapp_message_id' => $sent['message']['key']['id'] ?? null,
                'direction'           => 'out',
                'type'                => 'text',
                'body'                => $replyText,
                'status'              => 'sent',
                'sent_at'             => now(),
            ]);

            $chat->last_message_text = $replyText;
            $chat->last_message_type = 'text';
            $chat->last_message_at   = now();
            $chat->save();
        } catch (\Throwable $e) {
            if ($chatDirty) {
                $chat->save();
            }
            Log::error('WA Web AI bot reply failed: ' . $e->getMessage());
        }
    }
}
