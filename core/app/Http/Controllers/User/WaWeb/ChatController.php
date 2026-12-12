<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WaWeb\WaWebQuickReply;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\MessageParser;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle   = 'WhatsApp Web Chats';
        $user        = getParentUser();
        $allDevices  = WaDevice::where('user_id', $user->id)->latest()->get();

        // Check live state and auto-revive any dropped session that still holds saved WhatsApp credentials
        (new BaileysClient())->syncUserDevices($allDevices);

        $devices = $allDevices->filter(function (WaDevice $d) {
            return $d->status === 'authenticated'
                || ($d->status === 'connecting' && $d->last_connected_at !== null);
        })->values();

        $selectedDevice = $devices->firstWhere('id', $request->device_id) ?? $devices->first();
        $deviceId       = $selectedDevice?->id;

        $chats = $deviceId
            ? WaWebChat::where('user_id', $user->id)
                ->where('wa_device_id', $deviceId)
                ->where('jid', '!=', '0@s.whatsapp.net')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $activeChatId = (int) $request->input('chat_id', 0);
        $activeChat   = ($deviceId && $activeChatId) ? $chats->firstWhere('id', $activeChatId) : null;
        $quickReplies = WaWebQuickReply::where('user_id', $user->id)->latest()->get();

        return view('Template::user.wa_web.chats.index', compact(
            'pageTitle',
            'devices',
            'selectedDevice',
            'deviceId',
            'chats',
            'activeChat',
            'quickReplies'
        ));
    }

    public function poll(Request $request)
    {
        $user     = getParentUser();
        $deviceId = (int) $request->input('device_id', 0);
        $chatId   = (int) $request->input('chat_id', 0);
        $lastId   = (int) $request->input('last_id', 0);

        $device = $deviceId > 0 ? WaDevice::where('user_id', $user->id)->find($deviceId) : null;
        if ($device && $device->status === 'disconnected' && $device->last_connected_at) {
            (new BaileysClient())->syncOrReviveDevice($device);
        }

        $isConnectedDevice = $device && (
            $device->status === 'authenticated'
            || ($device->status === 'connecting' && $device->last_connected_at !== null)
        );

        if (!$isConnectedDevice) {
            return response()->json([
                'chats'          => [],
                'messages'       => [],
                'status_updates' => [],
                'disconnected'   => true,
            ]);
        }

        $chats = WaWebChat::where('user_id', $user->id)
            ->where('wa_device_id', $deviceId)
            ->where('jid', '!=', '0@s.whatsapp.net')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(150)
            ->get()
            ->map(fn (WaWebChat $c) => $this->serializeChat($c))
            ->values();

        $newMessages   = [];
        $statusUpdates = [];

        if ($chatId > 0) {
            $chat = WaWebChat::where('user_id', $user->id)->where('wa_device_id', $deviceId)->find($chatId);
            if ($chat) {
                $newMessages = $chat->messages()
                    ->where('id', '>', $lastId)
                    ->orderBy('id')
                    ->limit(50)
                    ->get()
                    ->map(fn (WaWebMessage $m) => $this->serializeMessage($m))
                    ->values();

                if ($lastId > 0) {
                    $statusUpdates = $chat->messages()
                        ->where('direction', 'out')
                        ->whereBetween('id', [max(1, $lastId - 60), $lastId])
                        ->whereNotNull('whatsapp_message_id')
                        ->get(['whatsapp_message_id', 'status'])
                        ->map(fn (WaWebMessage $m) => [
                            'whatsapp_message_id' => $m->whatsapp_message_id,
                            'status'              => $m->status,
                        ])
                        ->values();
                }

                if ($newMessages->isNotEmpty() && $chat->unread_count > 0) {
                    $chat->update(['unread_count' => 0]);
                }
            }
        }

        return response()->json([
            'chats'          => $chats,
            'messages'       => $newMessages,
            'status_updates' => $statusUpdates,
        ]);
    }

    public function messages(Request $request, $chatId)
    {
        $user  = getParentUser();
        $chat  = WaWebChat::where('user_id', $user->id)->with('device')->findOrFail($chatId);
        $limit = min(max((int) $request->input('limit', 60), 1), 200);

        if ($chat->unread_count > 0) {
            $chat->update(['unread_count' => 0]);
            try {
                if ($chat->device?->isAuthenticated()) {
                    (new BaileysClient())->markAsRead($chat->device->session_id, $chat->jid);
                }
            } catch (\Throwable $e) {
            }
        }

        $messages = $chat->messages()
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (WaWebMessage $m) => $this->serializeMessage($m));

        return response()->json([
            'chat'     => $this->serializeChat($chat),
            'messages' => $messages,
        ]);
    }

    public function startChat(Request $request)
    {
        $request->validate([
            'device_id' => 'required|integer',
            'phone'     => 'required|string|max:30',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->device_id);
        $digits = preg_replace('/\D+/', '', $request->phone);

        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return apiResponse('validation', 'error', ['Enter a valid phone number including country code (7 to 15 digits).']);
        }

        $jid  = $digits . '@s.whatsapp.net';
        $chat = WaWebChat::firstOrCreate(
            ['wa_device_id' => $device->id, 'jid' => $jid],
            [
                'user_id'      => $user->id,
                'phone_number' => $digits,
                'name'         => '+' . $digits,
                'is_group'     => false,
            ]
        );

        return apiResponse('started', 'success', ['Conversation opened.'], [
            'chat' => $this->serializeChat($chat),
        ]);
    }

    public function send(Request $request, $chatId)
    {
        $request->validate([
            'type'             => 'nullable|in:text,location,poll',
            'message'          => 'nullable|string',
            'media'            => 'nullable|file|max:20480',
            'is_voice_note'    => 'nullable|boolean',
            'latitude'         => 'nullable|numeric|between:-90,90',
            'longitude'        => 'nullable|numeric|between:-180,180',
            'poll_name'        => 'nullable|string|max:255',
            'poll_values'      => 'nullable|array|min:2|max:12',
            'selectable_count' => 'nullable|integer|min:1|max:12',
        ]);

        $reqType = (string) $request->input('type', 'text');
        if ($reqType === 'text' && !$request->filled('message') && !$request->hasFile('media')) {
            return apiResponse('validation', 'error', ['Message text or media file is required.']);
        }

        $user   = getParentUser();
        $chat   = WaWebChat::where('user_id', $user->id)->with('device')->findOrFail($chatId);
        $device = $chat->device;

        if (!$device || !$device->isAuthenticated()) {
            return apiResponse('disconnected', 'error', ['Selected WhatsApp device is not connected.']);
        }

        $type        = $reqType;
        $mediaPath   = null;
        $mediaTarget = null;
        $fileName    = null;
        $mediaMime   = null;
        $isVoiceNote = $request->boolean('is_voice_note', false);
        $metaPayload = [];
        $bodyText    = $request->message;

        if ($type === 'location') {
            $metaPayload = ['latitude' => (float) $request->latitude, 'longitude' => (float) $request->longitude];
            $bodyText    = sprintf('Location: %s, %s', $metaPayload['latitude'], $metaPayload['longitude']);
        } elseif ($type === 'poll') {
            $opts = array_values(array_unique(array_filter(array_map('trim', (array) $request->poll_values), fn ($v) => $v !== '')));
            if (count($opts) < 2) {
                return apiResponse('validation', 'error', ['Provide at least 2 distinct poll options.']);
            }
            $metaPayload = [
                'poll_name'        => trim((string) $request->poll_name),
                'poll_values'      => $opts,
                'selectable_count' => max(1, min(count($opts), (int) $request->input('selectable_count', 1))),
            ];
            $bodyText = 'Poll: ' . $metaPayload['poll_name'];
        }

        if ($request->hasFile('media')) {
            $file      = $request->file('media');
            $mediaMime = $file->getMimeType() ?: 'application/octet-stream';
            $fileName  = $file->getClientOriginalName();

            $relDir = "assets/uploads/wa_web/{$user->id}";
            $absDir = public_path($relDir);
            if (!is_dir($absDir)) {
                mkdir($absDir, 0755, true);
            }

            $cleanName = time() . '_' . substr(md5(uniqid()), 0, 6) . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $fileName);
            $file->move($absDir, $cleanName);

            $absPath   = $absDir . DIRECTORY_SEPARATOR . $cleanName;
            $mediaPath = "{$relDir}/{$cleanName}";

            // Convert voice notes to WhatsApp standard OGG Opus if ffmpeg is available
            if ($isVoiceNote && function_exists('shell_exec')) {
                $oggName = preg_replace('/\.[a-zA-Z0-9]+$/i', '', $cleanName) . '.ogg';
                $oggAbs  = $absDir . DIRECTORY_SEPARATOR . $oggName;
                $cmd     = sprintf('ffmpeg -y -i %s -vn -c:a libopus -b:a 32k -ar 48000 -ac 1 -avoid_negative_ts make_zero -f ogg %s 2>&1', escapeshellarg($absPath), escapeshellarg($oggAbs));
                @shell_exec($cmd);
                if (file_exists($oggAbs) && filesize($oggAbs) > 0) {
                    if ($absPath !== $oggAbs && file_exists($absPath)) {
                        @unlink($absPath);
                    }
                    $absPath   = $oggAbs;
                    $mediaPath = "{$relDir}/{$oggName}";
                    $fileName  = preg_replace('/\.[a-zA-Z0-9]+$/i', '', $fileName) . '.ogg';
                    $mediaMime = 'audio/ogg; codecs=opus';
                }
            }

            $mediaTarget = $absPath;

            if (str_starts_with($mediaMime, 'image/')) {
                $type = 'image';
            } elseif (str_starts_with($mediaMime, 'video/')) {
                $type = 'video';
            } elseif (str_starts_with($mediaMime, 'audio/')) {
                $type = 'audio';
            } else {
                $type = 'document';
            }
        }

        try {
            $payload = BaileysClient::formatMessagePayload($type, $bodyText, $mediaTarget, $fileName, $mediaMime, $isVoiceNote, $metaPayload);
            $sent    = (new BaileysClient())->sendMessage($device->session_id, $chat->jid, $payload, $chat->is_group);
            $sentTs  = (int) ($sent['message']['messageTimestamp'] ?? 0);
            $sentAt  = $sentTs > 0 ? MessageParser::timestampToLocal($sentTs) : now();

            $msg = WaWebMessage::create([
                'wa_device_id'        => $device->id,
                'wa_web_chat_id'      => $chat->id,
                'whatsapp_message_id' => $sent['message']['key']['id'] ?? null,
                'direction'           => 'out',
                'sender_name'         => $user->fullname ?: $user->username,
                'type'                => $type,
                'body'                => $bodyText,
                'media_path'          => $mediaPath,
                'media_mime'          => $mediaMime,
                'file_name'           => $fileName,
                'status'              => 'sent',
                'sent_at'             => $sentAt,
            ]);

            $chat->update([
                'last_message_text' => MessageParser::previewText($type, $bodyText, $fileName),
                'last_message_type' => $type,
                'last_message_at'   => $sentAt,
            ]);

            return apiResponse('sent', 'success', ['Message sent'], [
                'message' => $this->serializeMessage($msg),
                'chat'    => $this->serializeChat($chat),
            ]);
        } catch (\Throwable $e) {
            return apiResponse('error', 'error', [$e->getMessage()]);
        }
    }

    public function media($messageId)
    {
        $user = getParentUser();
        $msg  = WaWebMessage::whereHas('chat', fn ($q) => $q->where('user_id', $user->id))
            ->with(['device', 'chat'])
            ->findOrFail($messageId);

        $absPath = $msg->media_path ? public_path($msg->media_path) : '';

        if ((!$absPath || !file_exists($absPath)) && $msg->whatsapp_message_id && $msg->device?->isAuthenticated()) {
            $saved = MessageParser::downloadAndSaveMedia(
                $msg->device->session_id,
                $user->id,
                $msg->chat->jid,
                $msg->whatsapp_message_id,
                $msg->media_mime,
                $msg->file_name
            );
            if ($saved) {
                $msg->update($saved);
                $absPath = public_path($saved['media_path']);
            }
        }

        if (!$absPath || !file_exists($absPath)) {
            abort(404, 'Media file unavailable');
        }

        $mime     = $msg->media_mime ?: (mime_content_type($absPath) ?: 'application/octet-stream');
        $baseMime = explode(';', $mime)[0];
        $fileName = $msg->file_name ?: basename($absPath);
        $inline   = in_array($baseMime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'audio/ogg', 'audio/webm', 'audio/mpeg', 'audio/mp4', 'video/mp4', 'video/webm']);

        return response()->file($absPath, [
            'Content-Type'        => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . addslashes($fileName) . '"',
            'Cache-Control'       => 'private, max-age=86400',
        ]);
    }

    public function markRead($chatId)
    {
        $user = getParentUser();
        $chat = WaWebChat::where('user_id', $user->id)->with('device')->findOrFail($chatId);

        try {
            if ($chat->device?->isAuthenticated()) {
                (new BaileysClient())->markAsRead($chat->device->session_id, $chat->jid);
            }
            $chat->update(['unread_count' => 0]);
        } catch (\Throwable $e) {
        }

        return response()->json(['success' => true]);
    }

    public function sync(Request $request)
    {
        $request->validate([
            'device_id'         => 'required|integer',
            'chats_limit'       => 'nullable|integer|min:1|max:100',
            'download_messages' => 'nullable|boolean',
            'messages_limit'    => 'nullable|integer|min:1|max:50',
            'skip_existing'     => 'nullable|boolean',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->device_id);

        $chatsLimit       = (int) ($request->input('chats_limit') ?: $device->sync_chats_limit ?: 5);
        $downloadMessages = $request->has('download_messages')
            ? $request->boolean('download_messages')
            : (bool) $device->sync_download_messages;
        $messagesLimit    = (int) ($request->input('messages_limit') ?: $device->sync_messages_limit ?: 10);
        $skipExisting     = $request->boolean('skip_existing', false);

        $device->update([
            'sync_chats_limit'       => $chatsLimit,
            'sync_download_messages' => $downloadMessages,
            'sync_messages_limit'    => $messagesLimit,
        ]);

        try {
            $stats = MessageParser::syncDeviceChats($device, $chatsLimit, $downloadMessages, $messagesLimit, $skipExisting);

            $stats['chat_list'] = WaWebChat::where('user_id', $user->id)
                ->where('wa_device_id', $device->id)
                ->where('jid', '!=', '0@s.whatsapp.net')
                ->orderByDesc('last_message_at')
                ->orderByDesc('id')
                ->limit(150)
                ->get()
                ->map(fn (WaWebChat $c) => $this->serializeChat($c))
                ->values();

            $newChats    = (int) ($stats['new_chats'] ?? 0);
            $newMessages = (int) ($stats['new_messages'] ?? 0);
            $totalChats  = (int) ($stats['chats'] ?? 0);

            if ($newChats > 0) {
                $msg = "Downloaded {$newChats} new " . ($newChats === 1 ? 'chat' : 'chats')
                    . ($downloadMessages ? " and {$newMessages} new " . ($newMessages === 1 ? 'message' : 'messages') : '') . '.';
            } elseif ($skipExisting && $totalChats === 0) {
                $msg = 'No more new chats found on WhatsApp (recent chats are already in your inbox).';
            } else {
                $msg = "Checked {$totalChats} " . ($totalChats === 1 ? 'chat' : 'chats')
                    . ($downloadMessages ? ": {$newMessages} new " . ($newMessages === 1 ? 'message' : 'messages') . ' downloaded.' : '.');
            }

            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('synced', 'success', [$msg], $stats);
            }

            $notify[] = ['success', $msg];
            return back()->withNotify($notify);
        } catch (\Throwable $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('error', 'error', ['Failed to sync chats: ' . $e->getMessage()]);
            }

            $notify[] = ['error', 'Failed to sync chats: ' . $e->getMessage()];
            return back()->withNotify($notify);
        }
    }

    public function syncChatMessages(Request $request, $chatId)
    {
        $request->validate([
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $user  = getParentUser();
        $chat  = WaWebChat::where('user_id', $user->id)->with('device')->findOrFail($chatId);
        $limit = (int) $request->input('limit', $chat->device?->sync_messages_limit ?: 10);

        if (!$chat->device || !$chat->device->isAuthenticated()) {
            return apiResponse('disconnected', 'error', ['Device is not connected.']);
        }

        try {
            $remoteMessages = (new BaileysClient())->getChatMessages($chat->device->session_id, $chat->jid, $limit, $chat->is_group);
            usort($remoteMessages, fn ($a, $b) => ((int) ($a['messageTimestamp'] ?? 0)) <=> ((int) ($b['messageTimestamp'] ?? 0)));
            $checked  = 0;
            $newCount = 0;

            foreach ($remoteMessages as $rm) {
                $saved = MessageParser::persistBaileysMessage($chat->device, $chat, $rm, false);
                if ($saved) {
                    $checked++;
                    if ($saved->wasRecentlyCreated) {
                        $newCount++;
                    }
                    if (!$chat->last_message_at || ($saved->sent_at && $saved->sent_at->gte($chat->last_message_at)) || empty($chat->last_message_text)) {
                        $chat->last_message_text = MessageParser::previewText($saved->type, $saved->body, $saved->file_name);
                        $chat->last_message_type = $saved->type;
                        if ($saved->sent_at && (!$chat->last_message_at || $saved->sent_at->gt($chat->last_message_at))) {
                            $chat->last_message_at = $saved->sent_at;
                        }
                    }
                }
            }
            $chat->save();

            $msg = $newCount > 0
                ? "Loaded {$newCount} new previous " . ($newCount === 1 ? 'message' : 'messages') . " for this chat."
                : "Checked {$checked} " . ($checked === 1 ? 'message' : 'messages') . '; history is already up to date.';

            return apiResponse('synced', 'success', [$msg], [
                'count'     => $checked,
                'new_count' => $newCount,
                'messages'  => $chat->messages()->orderByDesc('sent_at')->orderByDesc('id')->limit(60)->get()->reverse()->values()->map(fn ($m) => $this->serializeMessage($m)),
            ]);
        } catch (\Throwable $e) {
            return apiResponse('error', 'error', ['Failed to load previous messages: ' . $e->getMessage()]);
        }
    }

    public function updateContact(Request $request, $chatId)
    {
        $request->validate([
            'name'         => 'nullable|string|max:150',
            'phone_number' => 'nullable|string|max:30',
        ]);

        $user = getParentUser();
        $chat = WaWebChat::where('user_id', $user->id)->findOrFail($chatId);

        if (!$chat->is_group && $request->has('phone_number')) {
            $rawPhone = trim((string) $request->input('phone_number', ''));
            if ($rawPhone === '') {
                if (str_contains($chat->jid, '@lid')) {
                    $chat->phone_number = '';
                }
            } else {
                $digits = preg_replace('/\D+/', '', $rawPhone);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    return apiResponse('validation', 'error', ['Enter a valid phone number including country code (7 to 15 digits).']);
                }
                $chat->phone_number = $digits;
            }
        }

        $name = trim((string) $request->input('name', ''));
        $chat->name = $name !== '' ? $name : MessageParser::formatPhoneDisplay($chat->jid, $chat->phone_number);
        $chat->save();

        return apiResponse('updated', 'success', ['Contact details updated.'], [
            'chat' => $this->serializeChat($chat),
        ]);
    }

    public function destroy(Request $request, $chatId)
    {
        $user = getParentUser();
        $chat = WaWebChat::where('user_id', $user->id)->findOrFail($chatId);

        $chat->messages()->delete();
        $chat->delete();

        if ($request->expectsJson() || $request->ajax()) {
            return apiResponse('deleted', 'success', ['Conversation deleted from OutReach.']);
        }

        $notify[] = ['success', 'Conversation deleted from OutReach.'];
        return back()->withNotify($notify);
    }

    private function serializeChat(WaWebChat $c): array
    {
        $displayPhone = MessageParser::formatPhoneDisplay($c->jid, $c->phone_number);
        $name         = ($c->name && $c->name !== 'Hidden Number') ? $c->name : $displayPhone;

        return [
            'id'                  => $c->id,
            'jid'                 => $c->jid,
            'phone_number'        => $displayPhone,
            'name'                => $name,
            'profile_picture_url' => $c->profile_picture_url,
            'is_group'            => (bool) $c->is_group,
            'last_message_text'   => $c->last_message_text ?? '',
            'last_message_type'   => $c->last_message_type ?? 'text',
            'last_time'           => $c->last_message_at ? $c->last_message_at->format('g:i A') : '',
            'unread_count'        => (int) $c->unread_count,
        ];
    }

    private function serializeMessage(WaWebMessage $m): array
    {
        $ts = $m->sent_at ? $m->sent_at->timestamp : ($m->created_at?->timestamp ?? time());

        return [
            'id'                  => $m->id,
            'whatsapp_message_id' => $m->whatsapp_message_id,
            'direction'           => $m->direction,
            'sender_name'         => $m->sender_name,
            'type'                => $m->type,
            'body'                => $m->body,
            'media_path'          => $m->media_path,
            'media_url'           => $m->type !== 'text' ? route('user.wa_web.chats.media', $m->id) : null,
            'media_mime'          => $m->media_mime,
            'file_name'           => $m->file_name,
            'status'              => $m->status,
            'sent_ts'             => $ts,
            'time_label'          => date('g:i A', $ts),
            'day_label'           => date('Y-m-d', $ts) === date('Y-m-d')
                ? 'Today'
                : (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('M j, Y', $ts)),
        ];
    }
}
