<?php

namespace App\Services\WaWeb;

use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;

/**
 * Shared WhatsApp Web helpers for JID normalization, message content extraction,
 * forward-only status progression, media downloading, and history syncing.
 */
class MessageParser
{
    public static function isIgnoredJid(?string $jid): bool
    {
        if (!$jid) {
            return true;
        }
        $lower = strtolower($jid);
        if ($lower === 'status@broadcast' || $lower === '0@s.whatsapp.net') {
            return true;
        }
        if (str_contains($lower, '@newsletter') || str_ends_with($lower, '@broadcast')) {
            return true;
        }
        return false;
    }

    public static function stripDeviceSuffix(string $jid): string
    {
        if (str_contains($jid, '@s.whatsapp.net') && str_contains($jid, ':')) {
            $phone = explode(':', explode('@', $jid)[0])[0];
            return $phone . '@s.whatsapp.net';
        }
        return $jid;
    }

    public static function normalizeJid(?string $rawJid, string $sessionId = '', ?string $altJid = null): ?string
    {
        if (self::isIgnoredJid($rawJid)) {
            return null;
        }

        $jid = (string) $rawJid;

        if (str_contains($jid, '@lid')) {
            if ($altJid && str_contains($altJid, '@s.whatsapp.net')) {
                return self::stripDeviceSuffix($altJid);
            }

            if ($sessionId !== '') {
                $resolved = self::lookupLidPhoneInBaileysDb($sessionId, $jid);
                if ($resolved) {
                    return self::stripDeviceSuffix($resolved);
                }
            }
        }

        $jid = self::stripDeviceSuffix($jid);
        if ($jid === '0@s.whatsapp.net') {
            return null;
        }

        return $jid;
    }

    public static function lookupLidPhoneInBaileysDb(string $sessionId, string $lidJid): ?string
    {
        $lidUser = explode(':', explode('@', $lidJid)[0])[0];
        if (!$lidUser) {
            return null;
        }

        try {
            $pdo = DB::connection()->getPdo();

            // 1. Check Baileys Signal LID-mapping session key
            $stmt = $pdo->prepare('SELECT data FROM `wa-sessions` WHERE sessionId = ? AND id = ? LIMIT 1');
            $stmt->execute([$sessionId, "lid-mapping-{$lidUser}_reverse"]);
            $pnData = $stmt->fetchColumn();
            if ($pnData) {
                $decoded = json_decode((string) $pnData, true);
                if (is_string($decoded) && $decoded !== '') {
                    return preg_replace('/\D/', '', $decoded) . '@s.whatsapp.net';
                }
            }

            // 2. Check wa-chats pnJid
            $stmtChat = $pdo->prepare('SELECT pnJid FROM `wa-chats` WHERE sessionId = ? AND (id = ? OR lidJid = ?) AND pnJid IS NOT NULL LIMIT 1');
            $stmtChat->execute([$sessionId, $lidJid, $lidJid]);
            $pnJid = $stmtChat->fetchColumn();
            if ($pnJid && str_contains((string) $pnJid, '@s.whatsapp.net')) {
                return (string) $pnJid;
            }

            // 3. Check wa-contacts (stored either in phoneNumber or id ending in @s.whatsapp.net)
            $stmtCt = $pdo->prepare("SELECT id, phoneNumber FROM `wa-contacts` WHERE sessionId = ? AND (id = ? OR lid = ?) AND (phoneNumber IS NOT NULL OR id LIKE '%@s.whatsapp.net') LIMIT 1");
            $stmtCt->execute([$sessionId, $lidJid, $lidJid]);
            $ctRow = $stmtCt->fetch(PDO::FETCH_ASSOC);
            if (!empty($ctRow['phoneNumber'])) {
                return preg_replace('/\D/', '', (string) $ctRow['phoneNumber']) . '@s.whatsapp.net';
            }
            if (!empty($ctRow['id']) && str_contains((string) $ctRow['id'], '@s.whatsapp.net')) {
                return self::stripDeviceSuffix((string) $ctRow['id']);
            }

            // 4. Check wa-messages previous chatId fallback
            $stmtMsg = $pdo->prepare("SELECT remoteJid FROM `wa-messages` WHERE sessionId = ? AND chatId = ? AND remoteJid LIKE '%@s.whatsapp.net' LIMIT 1");
            $stmtMsg->execute([$sessionId, $lidJid]);
            $foundJid = $stmtMsg->fetchColumn();
            if ($foundJid) {
                return (string) $foundJid;
            }
        } catch (\Throwable $e) {
            // Baileys DB unreachable or table absent; safely ignore
        }

        return null;
    }

    /**
     * Extract type, body, mimeType, fileName from a Baileys message payload.
     * Returns ['type' => '__skip__', ...] for protocol/system/empty packets.
     */
    public static function extractContent(array $msgContent): array
    {
        if (empty($msgContent)) {
            return ['type' => '__skip__', 'body' => null, 'mime' => null, 'file_name' => null];
        }

        // Skip internal WhatsApp system / key-distribution / context-only objects
        if (
            isset($msgContent['protocolMessage']) ||
            isset($msgContent['senderKeyDistributionMessage']) ||
            (count($msgContent) === 1 && isset($msgContent['messageContextInfo']))
        ) {
            return ['type' => '__skip__', 'body' => null, 'mime' => null, 'file_name' => null];
        }

        // Unwrap wrappers recursively (ephemeral, viewOnce, edited, documentWithCaption)
        foreach (['ephemeralMessage', 'viewOnceMessage', 'viewOnceMessageV2', 'viewOnceMessageV2Extension', 'editedMessage', 'documentWithCaptionMessage'] as $wrapper) {
            if (!empty($msgContent[$wrapper]['message']) && is_array($msgContent[$wrapper]['message'])) {
                return self::extractContent($msgContent[$wrapper]['message']);
            }
        }

        if (isset($msgContent['conversation'])) {
            return ['type' => 'text', 'body' => (string) $msgContent['conversation'], 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['extendedTextMessage'])) {
            return ['type' => 'text', 'body' => (string) ($msgContent['extendedTextMessage']['text'] ?? ''), 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['imageMessage'])) {
            return [
                'type'      => 'image',
                'body'      => (string) ($msgContent['imageMessage']['caption'] ?? ''),
                'mime'      => $msgContent['imageMessage']['mimetype'] ?? 'image/jpeg',
                'file_name' => null,
            ];
        }

        if (isset($msgContent['videoMessage'])) {
            return [
                'type'      => 'video',
                'body'      => (string) ($msgContent['videoMessage']['caption'] ?? ''),
                'mime'      => $msgContent['videoMessage']['mimetype'] ?? 'video/mp4',
                'file_name' => null,
            ];
        }

        if (isset($msgContent['audioMessage'])) {
            return [
                'type'      => 'audio',
                'body'      => '',
                'mime'      => $msgContent['audioMessage']['mimetype'] ?? 'audio/ogg; codecs=opus',
                'file_name' => null,
            ];
        }

        if (isset($msgContent['documentMessage'])) {
            return [
                'type'      => 'document',
                'body'      => (string) ($msgContent['documentMessage']['caption'] ?? ''),
                'mime'      => $msgContent['documentMessage']['mimetype'] ?? 'application/octet-stream',
                'file_name' => $msgContent['documentMessage']['fileName'] ?? 'Document',
            ];
        }

        if (isset($msgContent['stickerMessage'])) {
            return [
                'type'      => 'image',
                'body'      => 'Sticker',
                'mime'      => $msgContent['stickerMessage']['mimetype'] ?? 'image/webp',
                'file_name' => null,
            ];
        }

        if (isset($msgContent['locationMessage'])) {
            $name = $msgContent['locationMessage']['name'] ?? '';
            return ['type' => 'text', 'body' => 'Location' . ($name ? ": {$name}" : ''), 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['liveLocationMessage'])) {
            return ['type' => 'text', 'body' => 'Live Location', 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['contactMessage'])) {
            $name = $msgContent['contactMessage']['displayName'] ?? 'Contact';
            return ['type' => 'text', 'body' => "Contact: {$name}", 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['contactsArrayMessage'])) {
            return ['type' => 'text', 'body' => 'Shared Contacts', 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['pollCreationMessage']) || isset($msgContent['pollCreationMessageV3'])) {
            $poll = $msgContent['pollCreationMessage'] ?? $msgContent['pollCreationMessageV3'];
            $q    = $poll['name'] ?? 'Poll';
            return ['type' => 'text', 'body' => "Poll: {$q}", 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['reactionMessage'])) {
            $emoji = $msgContent['reactionMessage']['text'] ?? '';
            if ($emoji === '') {
                return ['type' => '__skip__', 'body' => null, 'mime' => null, 'file_name' => null];
            }
            return ['type' => 'text', 'body' => "Reacted with {$emoji}", 'mime' => null, 'file_name' => null];
        }

        // Ignore protocol stub/empty envelopes cleanly
        if (isset($msgContent['buttonsResponseMessage']['selectedDisplayText'])) {
            return ['type' => 'text', 'body' => (string) $msgContent['buttonsResponseMessage']['selectedDisplayText'], 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['listResponseMessage']['title'])) {
            return ['type' => 'text', 'body' => (string) $msgContent['listResponseMessage']['title'], 'mime' => null, 'file_name' => null];
        }

        if (isset($msgContent['interactiveMessage'])) {
            $header = $msgContent['interactiveMessage']['header'] ?? [];
            $text   = $msgContent['interactiveMessage']['body']['text'] ?? '';
            if (!empty($header['videoMessage'])) {
                return ['type' => 'video', 'body' => $text, 'mime' => 'video/mp4', 'file_name' => null];
            }
            if (!empty($header['imageMessage'])) {
                return ['type' => 'image', 'body' => $text, 'mime' => 'image/jpeg', 'file_name' => null];
            }
            if ($text !== '') {
                return ['type' => 'text', 'body' => $text, 'mime' => null, 'file_name' => null];
            }
        }

        return ['type' => '__skip__', 'body' => null, 'mime' => null, 'file_name' => null];
    }

    public static function previewText(string $type, ?string $body, ?string $fileName = null): string
    {
        $clean = trim((string) $body);
        return match ($type) {
            'image'    => $clean !== '' ? $clean : 'Photo',
            'video'    => $clean !== '' ? $clean : 'Video',
            'audio'    => 'Voice message',
            'document' => $fileName ? $fileName : ($clean !== '' ? $clean : 'Document'),
            default    => $clean !== '' ? $clean : '[Message]',
        };
    }

    public static function formatPhoneDisplay(string $jid, ?string $storedPhone = null): string
    {
        if (str_ends_with($jid, '@g.us')) {
            return 'WhatsApp Group';
        }
        $storedDigits = $storedPhone ? preg_replace('/\D/', '', $storedPhone) : '';
        if ($storedDigits !== '') {
            return '+' . $storedDigits;
        }
        if (str_contains($jid, '@lid')) {
            $lidDigits = preg_replace('/\D/', '', explode(':', explode('@', $jid)[0])[0]);
            $suffix    = $lidDigits !== '' ? substr($lidDigits, -4) : '';
            return $suffix !== '' ? 'WhatsApp User #' . $suffix : 'WhatsApp User';
        }
        $digits = preg_replace('/\D/', '', explode(':', explode('@', $jid)[0])[0]);
        if ($digits === '' || $digits === '0') {
            return 'Unknown';
        }
        return '+' . $digits;
    }

    public static function isPlaceholderName(?string $name): bool
    {
        if ($name === null || trim($name) === '' || is_numeric($name)) {
            return true;
        }
        return $name === 'Hidden Number'
            || $name === 'WhatsApp User'
            || str_starts_with($name, 'WhatsApp User #')
            || str_starts_with($name, '+');
    }

    /**
     * Store media under public/assets/uploads/wa_web/{userId}/ so it has no symlink dependency
     * and works directly with both local filesystem reads (for Baileys) and streaming routes.
     */
    public static function downloadAndSaveMedia(string $sessionId, int $userId, string $remoteJid, string $msgId, ?string $mimeHint = null, ?string $origFileName = null): ?array
    {
        try {
            $data = (new BaileysClient())->downloadMedia($sessionId, $remoteJid, $msgId);
            if (empty($data['base64'])) {
                return null;
            }

            $mime = $data['mimetype'] ?? $mimeHint ?? 'application/octet-stream';
            $ext  = self::mimeToExtension($mime);
            $fn   = !empty($data['fileName']) ? $data['fileName'] : (!empty($origFileName) ? $origFileName : "media_{$msgId}.{$ext}");
            $safe = time() . '_' . substr(md5($msgId), 0, 6) . '_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $fn);

            $relDir = "assets/uploads/wa_web/{$userId}";
            $absDir = public_path($relDir);
            if (!is_dir($absDir)) {
                mkdir($absDir, 0755, true);
            }

            file_put_contents($absDir . DIRECTORY_SEPARATOR . $safe, base64_decode($data['base64']));

            return [
                'media_path' => "{$relDir}/{$safe}",
                'media_mime' => $mime,
                'file_name'  => !empty($data['fileName']) ? $data['fileName'] : (!empty($origFileName) ? $origFileName : $safe),
            ];
        } catch (\Throwable $e) {
            Log::warning("WA Web media download failed [{$msgId}]: " . $e->getMessage());
            return null;
        }
    }

    public static function mimeToExtension(?string $mime): string
    {
        $base = strtolower(explode(';', (string) $mime)[0]);
        return match (trim($base)) {
            'audio/ogg'                         => 'ogg',
            'audio/webm'                        => 'webm',
            'audio/mpeg', 'audio/mp3'           => 'mp3',
            'audio/mp4', 'audio/m4a'            => 'm4a',
            'image/jpeg', 'image/jpg'           => 'jpg',
            'image/png'                         => 'png',
            'image/webp'                        => 'webp',
            'image/gif'                         => 'gif',
            'video/mp4'                         => 'mp4',
            'video/webm'                        => 'webm',
            'application/pdf'                   => 'pdf',
            default                             => explode('/', $base)[1] ?? 'bin',
        };
    }

    public static function timestampToLocal(int $ts): Carbon
    {
        return $ts > 0 ? Carbon::createFromTimestamp($ts, config('app.timezone')) : now();
    }

    public static function statusRank(string $status): int
    {
        return match ($status) {
            'failed'    => 0,
            'pending'   => 1,
            'sent'      => 2,
            'delivered' => 3,
            'read'      => 4,
            default     => -1,
        };
    }

    /**
     * Progress status strictly forward: pending -> sent -> delivered -> read.
     */
    public static function updateStatusForward(int $deviceId, string $msgId, string $newStatus): void
    {
        $newRank = self::statusRank($newStatus);
        if ($newRank < 0) {
            return;
        }

        if ($newStatus === 'failed') {
            WaWebMessage::where('wa_device_id', $deviceId)
                ->where('whatsapp_message_id', $msgId)
                ->where('status', 'pending')
                ->update(['status' => 'failed']);
            return;
        }

        $allowedPrev = match ($newRank) {
            2       => ['pending'],
            3       => ['pending', 'sent'],
            4       => ['pending', 'sent', 'delivered'],
            default => [],
        };

        if (!empty($allowedPrev)) {
            WaWebMessage::where('wa_device_id', $deviceId)
                ->where('whatsapp_message_id', $msgId)
                ->whereIn('status', $allowedPrev)
                ->update(['status' => $newStatus]);
        }
    }

    public static function mapBaileysStatus($raw): ?string
    {
        return match ($raw) {
            0, 'ERROR'               => 'failed',
            1, 'PENDING'             => 'pending',
            2, 'SERVER_ACK'          => 'sent',
            3, 'DELIVERY_ACK'        => 'delivered',
            4, 'READ', 5, 'PLAYED'   => 'read',
            default                  => null,
        };
    }

    /**
     * Persist a normalized message array from Baileys (used by both live webhook and history sync).
     */
    public static function persistBaileysMessage(WaDevice $device, WaWebChat $chat, array $msg, bool $downloadMedia = true): ?WaWebMessage
    {
        $key    = $msg['key'] ?? [];
        $msgId  = $key['id'] ?? null;
        $fromMe = (bool) ($key['fromMe'] ?? false);

        if (!$msgId) {
            return null;
        }

        $extracted = self::extractContent($msg['message'] ?? []);
        if ($extracted['type'] === '__skip__') {
            return null;
        }

        $existing = WaWebMessage::where('wa_device_id', $device->id)
            ->where('whatsapp_message_id', $msgId)
            ->first();

        $ts      = (int) ($msg['messageTimestamp'] ?? time());
        $sentAt  = self::timestampToLocal($ts);
        $mapped  = isset($msg['status']) ? self::mapBaileysStatus($msg['status']) : null;
        $status  = $mapped ?? ($fromMe ? 'sent' : 'delivered');

        if ($existing) {
            if ($mapped) {
                self::updateStatusForward($device->id, $msgId, $mapped);
            }
            return $existing;
        }

        $mediaPath = null;
        $mediaMime = $extracted['mime'];
        $fileName  = $extracted['file_name'];

        if ($downloadMedia && $extracted['type'] !== 'text') {
            $lookupJid = $key['chatId'] ?? $key['remoteJid'] ?? $chat->jid;
            $saved     = self::downloadAndSaveMedia($device->session_id, $device->user_id, $lookupJid, $msgId, $mediaMime, $fileName);
            if ($saved) {
                $mediaPath = $saved['media_path'];
                $mediaMime = $saved['media_mime'];
                $fileName  = $saved['file_name'];
            }
        }

        $senderName = $msg['pushName'] ?? null;
        if (empty($senderName) && !$fromMe) {
            $partJid = $key['participantAlt'] ?? ($key['participant'] ?? null);
            if ($partJid && str_contains($partJid, '@s.whatsapp.net')) {
                $senderName = '+' . explode(':', explode('@', $partJid)[0])[0];
            }
        }

        return WaWebMessage::create([
            'wa_device_id'        => $device->id,
            'wa_web_chat_id'      => $chat->id,
            'whatsapp_message_id' => $msgId,
            'direction'           => $fromMe ? 'out' : 'in',
            'sender_name'         => $senderName,
            'type'                => $extracted['type'],
            'body'                => $extracted['body'],
            'media_path'          => $mediaPath,
            'media_mime'          => $mediaMime,
            'file_name'           => $fileName,
            'status'              => $status,
            'sent_at'             => $sentAt,
        ]);
    }

    /**
     * Execute configurable chat + message sync for a connected device.
     */
    public static function syncDeviceChats(WaDevice $device, int $chatsLimit = 10, bool $downloadMessages = true, int $messagesLimit = 10, bool $skipExisting = false): array
    {
        $excludeJids = $skipExisting
            ? WaWebChat::where('wa_device_id', $device->id)->pluck('jid')->all()
            : [];

        $remoteChats = (new BaileysClient())->syncChats(
            $device->session_id,
            $chatsLimit,
            $downloadMessages ? $messagesLimit : 0,
            $excludeJids
        );

        $syncedChats    = 0;
        $newChats       = 0;
        $syncedMessages = 0;
        $newMessages    = 0;

        foreach ($remoteChats as $rc) {
            $jid = $rc['jid'] ?? null;
            if (!$jid || self::isIgnoredJid($jid)) {
                continue;
            }

            $isGroup     = (bool) ($rc['isGroup'] ?? str_ends_with($jid, '@g.us'));
            $lidJid      = $rc['lidJid'] ?? null;
            $phoneNumber = !empty($rc['phoneNumber'])
                ? $rc['phoneNumber']
                : ($isGroup || str_contains($jid, '@lid') ? '' : explode('@', $jid)[0]);
            $ts          = !empty($rc['timestamp']) ? (int) $rc['timestamp'] : 0;

            $chat = WaWebChat::where('wa_device_id', $device->id)->where('jid', $jid)->first();
            if (!$chat && $lidJid && $lidJid !== $jid) {
                $oldLidChat = WaWebChat::where('wa_device_id', $device->id)->where('jid', $lidJid)->first();
                if ($oldLidChat) {
                    $oldLidChat->jid = $jid;
                    $chat = $oldLidChat;
                }
            }
            if (!$chat) {
                $chat = new WaWebChat(['wa_device_id' => $device->id, 'jid' => $jid]);
            }
            $chat->user_id      = $device->user_id;
            $chat->phone_number = $phoneNumber !== '' ? $phoneNumber : ($chat->phone_number ?? '');
            $chat->is_group     = $isGroup;

            $displayName = !empty($rc['name']) ? $rc['name'] : self::formatPhoneDisplay($jid, $chat->phone_number);

            if (!empty($rc['name']) || self::isPlaceholderName($chat->name)) {
                $chat->name = $displayName;
            }
            if (!empty($rc['avatar'])) {
                $chat->profile_picture_url = $rc['avatar'];
            }
            if ($ts > 0 && (!$chat->last_message_at || $ts > $chat->last_message_at->timestamp)) {
                $chat->last_message_at = self::timestampToLocal($ts);
            }
            $isNewChat = !$chat->exists;
            $chat->save();
            $syncedChats++;
            if ($isNewChat) {
                $newChats++;
            }

            if ($downloadMessages && !empty($rc['messages']) && is_array($rc['messages'])) {
                $ordered = $rc['messages'];
                usort($ordered, fn ($a, $b) => ((int) ($a['messageTimestamp'] ?? 0)) <=> ((int) ($b['messageTimestamp'] ?? 0)));

                foreach ($ordered as $msg) {
                    $saved = self::persistBaileysMessage($device, $chat, $msg, false);
                    if ($saved) {
                        $syncedMessages++;
                        if ($saved->wasRecentlyCreated) {
                            $newMessages++;
                        }
                        if (!$chat->last_message_at || ($saved->sent_at && $saved->sent_at->gte($chat->last_message_at)) || empty($chat->last_message_text)) {
                            $chat->last_message_text = self::previewText($saved->type, $saved->body, $saved->file_name);
                            $chat->last_message_type = $saved->type;
                            if ($saved->sent_at && (!$chat->last_message_at || $saved->sent_at->gt($chat->last_message_at))) {
                                $chat->last_message_at = $saved->sent_at;
                            }
                        }
                    }
                }
                $chat->save();
            }
        }

        return [
            'chats'        => $syncedChats,
            'new_chats'    => $newChats,
            'messages'     => $syncedMessages,
            'new_messages' => $newMessages,
        ];
    }
}
