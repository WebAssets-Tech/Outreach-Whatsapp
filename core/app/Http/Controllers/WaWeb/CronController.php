<?php

namespace App\Http\Controllers\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebNumberCheck;
use App\Models\WaWeb\WaWebWarmer;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\NumberCheckRunner;
use Illuminate\Support\Facades\Log;

class CronController extends Controller
{
    public function dispatchCampaigns(): void
    {
        $campaigns = WaWebCampaign::whereIn('status', ['queued', 'processing'])
            ->where('scheduled_at', '<=', now())
            ->with('device')
            ->get();

        $client = new BaileysClient();

        foreach ($campaigns as $campaign) {
            $device = $campaign->device;
            if (!$device || !$device->isAuthenticated()) {
                continue;
            }

            $campaign->update(['status' => 'processing']);
            $items = $campaign->items()->where('status', 'pending')->take(25)->get();

            foreach ($items as $idx => $item) {
                if ($idx > 0) {
                    sleep(random_int(max(1, $campaign->delay_min_sec), max($campaign->delay_min_sec, $campaign->delay_max_sec)));
                }

                $text     = str_replace(['{{name}}', '{{phone}}'], [$item->recipient_name ?: $item->recipient_phone, $item->recipient_phone], (string) $campaign->body);
                $mediaUrl = $campaign->media_path ? url($campaign->media_path) : null;

                try {
                    $payload = BaileysClient::formatMessagePayload($campaign->message_type, $text, $mediaUrl);
                    $client->sendMessage($device->session_id, $item->recipient_phone, $payload);
                    $item->update(['status' => 'sent', 'sent_at' => now()]);
                    $campaign->increment('sent_count');
                } catch (\Throwable $e) {
                    $item->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
                    $campaign->increment('failed_count');
                }
            }

            if (!$campaign->items()->where('status', 'pending')->exists()) {
                $campaign->update(['status' => 'completed']);
            }
        }
    }

    public function dispatchDripCampaigns(): void
    {
        $drips = WaWebDripCampaign::where('status', 'active')
            ->where('stop_batch', false)
            ->with('device')
            ->get();

        $client = new BaileysClient();

        foreach ($drips as $drip) {
            $device = $drip->device;
            if (!$device || !$device->isAuthenticated()) {
                continue;
            }

            $steps = $drip->steps_json ?? [];
            $items = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
                ->where('status', 'pending')
                ->where('next_send_at', '<=', now())
                ->take(25)
                ->get();

            foreach ($items as $item) {
                $stepIndex = (int) $item->current_step;
                if (!isset($steps[$stepIndex])) {
                    $item->update(['status' => 'completed']);
                    continue;
                }

                $step = $steps[$stepIndex];
                $text = str_replace(['{{name}}', '{{phone}}'], [$item->recipient_name ?: $item->recipient_phone, $item->recipient_phone], (string) ($step['message'] ?? ''));

                try {
                    $payload = BaileysClient::formatMessagePayload('text', $text);
                    $client->sendMessage($device->session_id, $item->recipient_phone, $payload);

                    $nextStep = $stepIndex + 1;
                    if (isset($steps[$nextStep])) {
                        $item->update([
                            'current_step' => $nextStep,
                            'next_send_at' => now()->addHours((int) ($steps[$nextStep]['delay_hours'] ?? 24)),
                        ]);
                    } else {
                        $item->update(['current_step' => $nextStep, 'status' => 'completed']);
                    }
                } catch (\Throwable $e) {
                    $item->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
                }
            }

            if (!WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)->where('status', 'pending')->exists()) {
                $drip->update(['status' => 'completed']);
            }
        }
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
        } catch (\Throwable $e) {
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
