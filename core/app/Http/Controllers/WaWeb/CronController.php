<?php

namespace App\Http\Controllers\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebNumberCheck;
use App\Models\WaWeb\WaWebWarmer;
use App\Models\WaWeb\WaWebWarmerLog;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\NumberCheckRunner;
use App\Services\WaWeb\TemplatePayloadBuilder;
use App\Services\WaWeb\WaWebDripService;
use Illuminate\Support\Facades\Log;

class CronController extends Controller
{
    public function dispatchCampaigns(): void
    {
        $campaigns = WaWebCampaign::whereIn('status', ['queued', 'processing'])
            ->where('scheduled_at', '<=', now())
            ->with(['device', 'template'])
            ->get();

        $client     = new BaileysClient();
        $dripHelper = new WaWebDripService($client);

        foreach ($campaigns as $campaign) {
            // Overlap lock with 30-min stale recovery
            if ($campaign->is_processing && $campaign->last_run_at && $campaign->last_run_at->gt(now()->subMinutes(30))) {
                continue;
            }

            $device = $campaign->device;
            if (!$device) {
                continue;
            }

            $campaign->update([
                'is_processing' => true,
                'last_run_at'   => now(),
                'status'        => 'processing',
                'pause_reason'  => null,
            ]);

            try {
                $client->syncOrReviveDevice($device);
                $device->refresh();
                if ($device->status !== 'authenticated') {
                    $campaign->update([
                        'status'       => 'paused',
                        'pause_reason' => 'WhatsApp session is disconnected.',
                    ]);
                    continue;
                }

                $items      = $campaign->items()->where('status', 'pending')->take(25)->get();
                $pausedBan  = false;

                foreach ($items as $idx => $item) {
                    if ($idx > 0 && !app()->runningUnitTests()) {
                        sleep(random_int(max(1, $campaign->delay_min_sec), max($campaign->delay_min_sec, $campaign->delay_max_sec)));
                    }

                    $vars = [
                        'name'  => $item->recipient_name ?: $item->recipient_phone,
                        'phone' => $item->recipient_phone,
                    ];

                    if ($campaign->template_id && $campaign->template) {
                        $payload = TemplatePayloadBuilder::fromTemplate($campaign->template, $vars);
                    } elseif (!empty($campaign->meta)) {
                        $payload = TemplatePayloadBuilder::buildBaileysPayload($campaign->message_type ?: 'text', $campaign->meta, $vars);
                    } else {
                        $text     = TemplatePayloadBuilder::replaceShortcodes((string) $campaign->body, $vars);
                        $mediaUrl = MediaStorage::resolveTarget($campaign->media_path);
                        $payload  = BaileysClient::formatMessagePayload($campaign->message_type ?: 'text', $text, $mediaUrl);
                    }

                    try {
                        $client->sendMessage($device->session_id, $item->recipient_phone, $payload);
                        $item->update(['status' => 'sent', 'sent_at' => now(), 'error_message' => null]);
                        $campaign->increment('sent_count');
                    } catch (\Throwable $e) {
                        $errMsg = $e->getMessage();
                        $item->update(['status' => 'failed', 'error_message' => $errMsg]);
                        $campaign->increment('failed_count');

                        if ($dripHelper->isBanOrRateLimit($errMsg)) {
                            $campaign->update([
                                'status'       => 'paused',
                                'pause_reason' => 'Auto-paused for safety: ' . $errMsg,
                            ]);
                            $pausedBan = true;
                            break;
                        }
                    }
                }

                if (!$pausedBan && !$campaign->items()->where('status', 'pending')->exists()) {
                    $campaign->update(['status' => 'completed']);
                }
            } finally {
                WaWebCampaign::where('id', $campaign->id)->update(['is_processing' => false]);
            }
        }
    }

    public function dispatchDripCampaigns(): void
    {
        (new WaWebDripService())->processDueCampaigns();
    }

    public function runWarmers(): void
    {
        $warmers = WaWebWarmer::where('is_active', true)->get();
        foreach ($warmers as $warmer) {
            if ($warmer->last_run_at && $warmer->last_run_at->addMinutes($warmer->interval_minutes)->isFuture()) {
                continue;
            }
            if ($warmer->sent_today >= $warmer->daily_limit) {
                continue;
            }
            $this->executeWarmer($warmer);
        }
    }

    public function executeWarmer(WaWebWarmer $warmer): void
    {
        $devices = WaDevice::whereIn('id', $warmer->device_ids ?? [])
            ->where('status', 'authenticated')
            ->whereNotNull('phone_number')
            ->get();

        if ($devices->count() < 2) {
            return;
        }

        $messages = $warmer->messages_json ?? ['Hello!'];
        $sender   = $devices->random();
        $receiver = $devices->where('id', '!=', $sender->id)->random();
        $text     = $messages[array_rand($messages)];

        try {
            (new BaileysClient())->sendMessage($sender->session_id, $receiver->phone_number, ['text' => $text]);
            $warmer->increment('sent_today');
            $warmer->update(['last_run_at' => now()]);
            WaWebWarmerLog::create([
                'wa_web_warmer_id'   => $warmer->id,
                'sender_device_id'   => $sender->id,
                'receiver_device_id' => $receiver->id,
                'message'            => $text,
                'status'             => 'sent',
            ]);
        } catch (\Throwable $e) {
            WaWebWarmerLog::create([
                'wa_web_warmer_id'   => $warmer->id,
                'sender_device_id'   => $sender->id,
                'receiver_device_id' => $receiver->id,
                'message'            => $text,
                'status'             => 'failed',
                'error_message'      => $e->getMessage(),
            ]);
            Log::warning('WA Web warmer failed: ' . $e->getMessage());
        }
    }

    public function runNumberChecks(): void
    {
        $checks = WaWebNumberCheck::whereIn('status', ['pending', 'processing'])
            ->with('device')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $runner = new NumberCheckRunner();
        foreach ($checks as $check) {
            $runner->processBatch($check, 50);
        }
    }

    /**
     * Periodic 24/7 health check across all active/previously-linked WhatsApp Web sessions.
     * Ensures dropped Node sockets with saved WhatsApp credentials are automatically revived.
     */
    public function checkDeviceConnections(): array
    {
        $devices = WaDevice::where(function ($q) {
            $q->where('status', '!=', 'disconnected')
                ->orWhereNotNull('last_connected_at');
        })->orderBy('id')->get();

        $summary = [
            'checked'       => 0,
            'authenticated' => 0,
            'reviving'      => 0,
            'disconnected'  => 0,
            'server_online' => true,
        ];

        $client = new BaileysClient();
        foreach ($devices as $device) {
            if (!$client->syncOrReviveDevice($device)) {
                $summary['server_online'] = false;
                Log::warning('WA Web session health check skipped: Baileys server is unreachable.');
                break;
            }

            $summary['checked']++;
            if ($device->status === 'authenticated') {
                $summary['authenticated']++;
            } elseif ($device->status === 'connecting') {
                $summary['reviving']++;
            } else {
                $summary['disconnected']++;
            }
        }

        if ($summary['checked'] > 0) {
            Log::info('WA Web session health check completed', $summary);
        }

        return $summary;
    }
}
