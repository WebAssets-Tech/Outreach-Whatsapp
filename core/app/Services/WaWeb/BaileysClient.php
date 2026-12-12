<?php

namespace App\Services\WaWeb;

use App\Models\WaWeb\WaDevice;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class BaileysClient
{
    private string $baseUrl;
    private string $apiKey;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = config('wa_web.server_url');
        $this->apiKey  = (string) config('wa_web.api_key');
        $this->timeout = (int) config('wa_web.timeout', 30);
    }

    private function client(?int $timeout = null)
    {
        return Http::timeout($timeout ?? $this->timeout)
            ->withHeaders([
                'apikey' => $this->apiKey,
                'Accept' => 'application/json',
            ]);
    }

    public function listSessions(): array
    {
        $response = $this->client()->get("{$this->baseUrl}/sessions/list");
        return $response->json('data') ?? [];
    }

    /**
     * Probe Node/Baileys server connectivity, API key validity, and active sessions.
     * Uses a short timeout so admin diagnostics remain responsive when offline.
     */
    public function probeServerHealth(int $timeout = 3): array
    {
        $startedAt = microtime(true);
        $result    = [
            'server_url'        => $this->baseUrl,
            'connected'         => false,
            'api_authenticated' => false,
            'latency_ms'        => null,
            'message'           => 'Server unreachable',
            'live_sessions'     => [],
        ];

        try {
            $rootRes              = Http::timeout($timeout)->acceptJson()->get("{$this->baseUrl}/");
            $result['latency_ms'] = (int) round((microtime(true) - $startedAt) * 1000);

            if (!$rootRes->successful()) {
                $result['message'] = 'HTTP ' . $rootRes->status() . ' from WhatsApp server';
                return $result;
            }

            $result['connected'] = true;
            $listRes             = $this->client($timeout)->get("{$this->baseUrl}/sessions/list");
            $listJson            = $listRes->json() ?? [];

            if ($listRes->successful() && !empty($listJson['success'])) {
                $result['api_authenticated'] = true;
                $result['live_sessions']     = is_array($listJson['data'] ?? null) ? $listJson['data'] : [];
                $result['message']           = $rootRes->json('message') ?: 'Welcome to the WhatsApp API';
            } else {
                $result['message'] = $listJson['message'] ?? ('Authentication HTTP ' . $listRes->status());
            }
        } catch (\Throwable $e) {
            $result['latency_ms'] = (int) round((microtime(true) - $startedAt) * 1000);
            $result['message']    = $e->getMessage();
        }

        return $result;
    }

    /**
     * Combine live Node server health with local WA Web device stats and hourly cron state.
     */
    public function getServerSummary(int $timeout = 3): array
    {
        $probe = $this->probeServerHealth($timeout);

        $deviceStats = [
            'total'         => 0,
            'authenticated' => 0,
            'connecting'    => 0,
            'disconnected'  => 0,
            'last_check_at' => null,
        ];

        if (Schema::hasTable('wa-devices')) {
            $deviceStats['total']         = WaDevice::count();
            $deviceStats['authenticated'] = WaDevice::where('status', 'authenticated')->count();
            $deviceStats['connecting']    = WaDevice::where('status', 'connecting')->count();
            $deviceStats['disconnected']  = WaDevice::where('status', 'disconnected')->count();
            $latestCheck                  = WaDevice::whereNotNull('last_health_check_at')->max('last_health_check_at');
            $deviceStats['last_check_at'] = $latestCheck ? Carbon::parse($latestCheck) : null;
        }

        $cronJob = null;
        if (Schema::hasTable('cron_jobs')) {
            $cronJob = DB::table('cron_jobs')
                ->where('alias', 'wa_web_session_health_check')
                ->select('last_run', 'next_run', 'is_running')
                ->first();
        }

        return $probe + [
            'devices'  => $deviceStats,
            'cron_job' => $cronJob,
        ];
    }

    public function createSession(string $sessionId, string $typeAuth = 'qr', ?string $phoneNumber = null): array
    {
        $payload = [
            'id'       => $sessionId,
            'typeAuth' => $typeAuth,
        ];

        if ($typeAuth === 'code' && $phoneNumber) {
            $payload['phoneNumber'] = preg_replace('/\D+/', '', $phoneNumber);
        }

        $response = $this->client()->post("{$this->baseUrl}/sessions/add", $payload);
        $data     = $response->json() ?? [];

        if ($response->failed() || empty($data['success'])) {
            throw new Exception($data['message'] ?? 'Unable to initialize WhatsApp Web session. Ensure the Node server is running.');
        }

        return $data;
    }

    public function getSessionStatus(string $sessionId): array
    {
        $response = $this->client(5)->get("{$this->baseUrl}/sessions/status/{$sessionId}");
        return $response->json() ?? ['success' => false, 'data' => ['status' => 'disconnected']];
    }

    public function restartSession(string $sessionId): array
    {
        $response = $this->client()->get("{$this->baseUrl}/sessions/restart/{$sessionId}");
        return $response->json() ?? [];
    }

    public function reviveSession(string $sessionId): array
    {
        $response = $this->client(5)->post("{$this->baseUrl}/sessions/revive/{$sessionId}");
        return $response->json() ?? [
            'success' => false,
            'data'    => ['status' => 'disconnected', 'hasCredentials' => false],
        ];
    }

    /**
     * Check live server state for a device and silently revive its session if saved auth exists.
     * Returns false when the Node server itself is unreachable so callers can stop probing remaining rows.
     */
    public function syncOrReviveDevice(WaDevice $device): bool
    {
        try {
            $res = $this->reviveSession($device->session_id);
        } catch (\Throwable $e) {
            return false;
        }

        if (empty($res['success']) || !is_array($res['data'] ?? null)) {
            return true;
        }

        $data           = $res['data'];
        $remoteStatus   = $data['status'] ?? null;
        $hasCredentials = (bool) ($data['hasCredentials'] ?? false);

        $device->last_health_check_at = now();

        if ($remoteStatus === 'authenticated') {
            $device->status            = 'authenticated';
            $device->last_connected_at = $device->last_connected_at ?? now();
            $device->qr_code           = null;
            $device->pairing_code      = null;
            $device->save();
        } elseif ($hasCredentials || $remoteStatus === 'connecting') {
            $device->status = 'connecting';
            if (!empty($data['revived'])) {
                $device->qr_code = null;
            }
            $device->save();
        } elseif ($device->status !== 'disconnected' || $device->qr_code !== null) {
            $device->status  = 'disconnected';
            $device->qr_code = null;
            $device->save();
        } else {
            $device->save();
        }

        return true;
    }

    /**
     * Sync/revive multiple devices, aborting early if the Baileys microservice is offline.
     *
     * @param  iterable<int, WaDevice>|Collection<int, WaDevice> $devices
     */
    public function syncUserDevices(iterable $devices): void
    {
        foreach ($devices as $device) {
            if ($device->status === 'disconnected' && !$device->last_connected_at) {
                continue;
            }
            if (!$this->syncOrReviveDevice($device)) {
                break;
            }
        }
    }

    public function deleteSession(string $sessionId): array
    {
        $response = $this->client()->delete("{$this->baseUrl}/sessions/delete/{$sessionId}");
        return $response->json() ?? [];
    }

    public function sendMessage(string $sessionId, string $receiver, array $messagePayload, bool $isGroup = false): array
    {
        $url      = "{$this->baseUrl}/chats/send?id=" . urlencode($sessionId);
        $response = $this->client(90)->post($url, [
            'receiver' => $receiver,
            'isGroup'  => $isGroup,
            'message'  => $messagePayload,
        ]);

        $data = $response->json() ?? [];

        if ($response->failed() || empty($data['success'])) {
            throw new Exception($data['message'] ?? 'Failed to send WhatsApp Web message.');
        }

        return $data['data'] ?? [];
    }

    public function getChatList(string $sessionId, int $limit = 30): array
    {
        $response = $this->client()->get("{$this->baseUrl}/chats", [
            'id'    => $sessionId,
            'limit' => $limit,
        ]);

        return $response->json('data') ?? [];
    }

    public function syncChats(string $sessionId, int $chatsLimit = 10, int $messagesLimit = 10, array $excludeJids = []): array
    {
        $url      = "{$this->baseUrl}/chats/sync?id=" . urlencode($sessionId);
        $response = $this->client(60)->post($url, [
            'chatsLimit'    => $chatsLimit,
            'messagesLimit' => $messagesLimit,
            'excludeJids'   => array_values($excludeJids),
        ]);

        if ($response->failed()) {
            throw new Exception($response->json('message') ?? 'WhatsApp server failed to sync chats.');
        }

        return $response->json('data.chats') ?? [];
    }

    public function getChatMessages(string $sessionId, string $jid, int $limit = 15, bool $isGroup = false): array
    {
        $encodedJid = urlencode($jid);
        $response   = $this->client()->get("{$this->baseUrl}/chats/{$encodedJid}", [
            'id'      => $sessionId,
            'limit'   => $limit,
            'isGroup' => $isGroup ? 'true' : 'false',
        ]);

        return $response->json('data.messages') ?? [];
    }

    public function markAsRead(string $sessionId, string $jid): array
    {
        $url = "{$this->baseUrl}/chats/mark-as-read?id=" . urlencode($sessionId);
        return $this->client()->post($url, ['jid' => $jid])->json() ?? [];
    }

    public function downloadMedia(string $sessionId, string $remoteJid, string $messageId): ?array
    {
        $url      = "{$this->baseUrl}/chats/download-media?id=" . urlencode($sessionId);
        $response = $this->client(60)->post($url, [
            'remoteJid' => $remoteJid,
            'messageId' => $messageId,
        ]);

        if ($response->failed()) {
            return null;
        }

        return $response->json('data');
    }

    public function getProfilePicture(string $sessionId, string $jid, bool $isGroup = false): ?string
    {
        $url      = "{$this->baseUrl}/misc/profile-picture?id=" . urlencode($sessionId);
        $response = $this->client(10)->post($url, [
            'jid'     => $jid,
            'isGroup' => $isGroup,
        ]);

        if ($response->successful() && !empty($response->json('data')) && is_string($response->json('data'))) {
            return $response->json('data');
        }

        return null;
    }

    public function getMyProfile(string $sessionId): ?array
    {
        $url      = "{$this->baseUrl}/misc/my-profile?id=" . urlencode($sessionId);
        $response = $this->client(10)->post($url, []);

        return $response->successful() ? $response->json('data') : null;
    }

    public function getGroupMetadata(string $sessionId, string $groupJid): array
    {
        $response = $this->client(10)->get("{$this->baseUrl}/groups/meta/" . urlencode($groupJid), [
            'id' => $sessionId,
        ]);

        return $response->json('data') ?? [];
    }

    public function getGroups(string $sessionId): array
    {
        $response = $this->client()->get("{$this->baseUrl}/groups", ['id' => $sessionId]);
        return $response->json('data') ?? [];
    }

    public function checkOnWhatsApp(string $sessionId, string $phone): bool
    {
        try {
            return $this->checkOnWhatsAppDetailed($sessionId, $phone)['exists'];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check a single phone number against WhatsApp and return normalized status details.
     *
     * @return array{phone: string, exists: bool, jid: ?string}
     */
    public function checkOnWhatsAppDetailed(string $sessionId, string $phone): array
    {
        $cleaned  = preg_replace('/\D+/', '', $phone);
        $url      = "{$this->baseUrl}/misc/check-on-whatsapp?id=" . urlencode($sessionId);
        $response = $this->client(20)->post($url, [
            'phone' => $cleaned,
            'jid'   => $cleaned,
        ]);
        $json     = $response->json() ?? [];

        if ($response->failed() || empty($json['success'])) {
            throw new Exception($json['message'] ?? 'Failed to check WhatsApp number on Node server.');
        }

        $data = $json['data'] ?? [];
        if (array_is_list($data)) {
            $first  = $data[0] ?? [];
            $exists = (bool) ($first['exists'] ?? false);

            return [
                'phone'  => $cleaned,
                'exists' => $exists,
                'jid'    => $exists ? ($first['jid'] ?? null) : null,
            ];
        }

        $exists = (bool) ($data['exists'] ?? false);

        return [
            'phone'  => (string) ($data['phone'] ?? $cleaned),
            'exists' => $exists,
            'jid'    => $exists ? ($data['jid'] ?? null) : null,
        ];
    }

    /**
     * Batch-check up to 100 phone numbers per request against a connected WhatsApp session.
     *
     * @param  array<int, string> $phones
     * @return array<string, array{phone: string, exists: bool, jid: ?string}>
     */
    public function checkManyOnWhatsApp(string $sessionId, array $phones): array
    {
        $cleaned = array_values(array_unique(array_filter(array_map(
            fn ($p) => preg_replace('/\D+/', '', (string) $p),
            $phones
        ), fn ($d) => strlen($d) >= 6 && strlen($d) <= 16)));

        if ($cleaned === []) {
            return [];
        }

        $url      = "{$this->baseUrl}/misc/check-on-whatsapp?id=" . urlencode($sessionId);
        $response = $this->client(60)->post($url, ['phones' => $cleaned]);
        $json     = $response->json() ?? [];

        if ($response->failed() || empty($json['success'])) {
            throw new Exception($json['message'] ?? 'Failed to check WhatsApp numbers on Node server.');
        }

        $results = $json['data']['results'] ?? [];
        $mapped  = [];

        foreach ($results as $entry) {
            if (!is_array($entry) || empty($entry['phone'])) {
                continue;
            }
            $digits          = (string) $entry['phone'];
            $exists          = (bool) ($entry['exists'] ?? false);
            $mapped[$digits] = [
                'phone'  => $digits,
                'exists' => $exists,
                'jid'    => $exists ? ($entry['jid'] ?? null) : null,
            ];
        }

        foreach ($cleaned as $digits) {
            if (!isset($mapped[$digits])) {
                $mapped[$digits] = ['phone' => $digits, 'exists' => false, 'jid' => null];
            }
        }

        return $mapped;
    }

    public static function formatMessagePayload(
        string $type,
        ?string $body,
        ?string $mediaTarget = null,
        ?string $fileName = null,
        ?string $mimeType = null,
        bool $isVoiceNote = false,
        array $meta = []
    ): array {
        return match ($type) {
            'image' => array_filter([
                'image'    => ['url' => $mediaTarget],
                'caption'  => (string) $body,
                'mimetype' => $mimeType,
            ], fn ($v) => $v !== null),
            'video' => array_filter([
                'video'       => ['url' => $mediaTarget],
                'caption'     => (string) $body,
                'mimetype'    => $mimeType,
                'gifPlayback' => (bool) ($meta['gifPlayback'] ?? false),
            ], fn ($v) => $v !== null),
            'audio' => array_filter([
                'audio'    => ['url' => $mediaTarget],
                'ptt'      => $isVoiceNote || (bool) ($meta['ptt'] ?? false),
                'mimetype' => $mimeType ?? (($isVoiceNote || !empty($meta['ptt'])) ? 'audio/ogg; codecs=opus' : null),
            ], fn ($v) => $v !== null),
            'document' => array_filter([
                'document' => ['url' => $mediaTarget],
                'fileName' => $fileName ?: ($meta['document_name'] ?? 'document'),
                'caption'  => (string) $body,
                'mimetype' => $mimeType ?? 'application/octet-stream',
            ], fn ($v) => $v !== null),
            'location' => [
                'location' => [
                    'degreesLatitude'  => (float) ($meta['latitude'] ?? 0),
                    'degreesLongitude' => (float) ($meta['longitude'] ?? 0),
                ],
            ],
            'poll' => [
                'poll' => [
                    'name'            => (string) ($meta['poll_name'] ?? $body),
                    'values'          => array_values(array_filter(array_map('strval', (array) ($meta['poll_values'] ?? [])), fn ($v) => $v !== '')),
                    'selectableCount' => max(1, (int) ($meta['selectable_count'] ?? 1)),
                ],
            ],
            default => ['text' => (string) $body],
        };
    }
}
