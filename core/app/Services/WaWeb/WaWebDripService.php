<?php

namespace App\Services\WaWeb;

use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class WaWebDripService
{
    public const STALE_LOCK_MINUTES = 30;

    public const BAN_INDICATORS = [
        'rate-limit',
        'rate limit',
        'too many',
        'spam',
        'banned',
        'blocked',
        'loggedout',
        'logged out',
        'session closed',
        '403',
        '429',
        'unauthorized',
        'unpaired',
        'connection closed',
        'not connected',
    ];

    public static bool $skipDelayForTests = false;

    private BaileysClient $client;

    public function __construct(?BaileysClient $client = null)
    {
        $this->client = $client ?? new BaileysClient();
    }

    /**
     * Dispatch all due active drip campaigns safely with anti-ban controls.
     */
    public function processDueCampaigns(bool $ignoreSchedule = false): array
    {
        $query = WaWebDripCampaign::where('status', 'active')
            ->where('stop_batch', false)
            ->orderBy('next_run_at');

        if (!$ignoreSchedule) {
            $query->where(function ($q) {
                $q->whereNull('next_run_at')
                    ->orWhere('next_run_at', '<=', now());
            });
        }

        $drips = $query->get();

        $summary = [
            'campaigns_checked' => $drips->count(),
            'campaigns_ran'     => 0,
            'sent'              => 0,
            'partial'           => 0,
            'failed'            => 0,
            'paused'            => 0,
        ];

        foreach ($drips as $drip) {
            $res = $this->processCampaign($drip, $ignoreSchedule);
            if (!empty($res['ran'])) {
                $summary['campaigns_ran']++;
            }
            $summary['sent']    += $res['sent'] ?? 0;
            $summary['partial'] += $res['partial'] ?? 0;
            $summary['failed']  += $res['failed'] ?? 0;
            if (!empty($res['paused'])) {
                $summary['paused']++;
            }
        }

        return $summary;
    }

    /**
     * Execute a single drip campaign batch respecting lock, device/template rotation, delays, and stop_batch.
     */
    public function processCampaign(WaWebDripCampaign $drip, bool $force = false): array
    {
        $drip->refresh();
        $result = ['ran' => false, 'sent' => 0, 'partial' => 0, 'failed' => 0, 'paused' => false, 'reason' => null];

        if ($drip->status !== 'active' && !$force) {
            $result['reason'] = 'Campaign is not active.';
            return $result;
        }
        if ($drip->stop_batch && !$force) {
            $drip->update(['stop_batch' => false, 'status' => 'paused', 'pause_reason' => 'Stopped before batch start.']);
            $result['paused'] = true;
            $result['reason'] = 'Stopped by stop_batch flag.';
            return $result;
        }
        if ($drip->is_processing && !$force && !$drip->isLockStale(self::STALE_LOCK_MINUTES)) {
            $result['reason'] = 'Campaign already processing.';
            return $result;
        }

        // Acquire overlap lock
        $drip->update([
            'is_processing' => true,
            'last_run_at'   => now(),
            'pause_reason'  => null,
            'stop_batch'    => false,
        ]);

        try {
            $devices = $this->resolveAndReviveDevices($drip);
            if ($devices->isEmpty()) {
                $msg = 'No authenticated WhatsApp Web device available for this drip campaign.';
                $drip->update([
                    'status'        => 'paused',
                    'pause_reason'  => $msg,
                    'is_processing' => false,
                ]);
                $result['paused'] = true;
                $result['reason'] = $msg;
                return $result;
            }

            $result['ran'] = true;

            $isLegacySequence = !empty($drip->steps_json) && empty($drip->meta) && empty($drip->template_id) && empty($drip->template_ids);
            if ((($drip->drip_mode ?: 'daily_batch') === 'sequence' || $isLegacySequence) && !empty($drip->steps_json)) {
                return $this->runSequenceBatch($drip, $devices, $force, $result);
            }

            return $this->runDailyBatch($drip, $devices, $force, $result);
        } finally {
            WaWebDripCampaign::where('id', $drip->id)->update(['is_processing' => false]);
        }
    }

    private function resolveAndReviveDevices(WaWebDripCampaign $drip): Collection
    {
        $ids = [];
        if ($drip->is_device_rotation && is_array($drip->device_ids) && count($drip->device_ids) > 0) {
            $ids = array_values(array_unique(array_map('intval', $drip->device_ids)));
        } elseif ($drip->wa_device_id) {
            $ids = [(int) $drip->wa_device_id];
        }

        if ($ids === []) {
            return collect();
        }

        $devices = WaDevice::where('user_id', $drip->user_id)->whereIn('id', $ids)->orderBy('id')->get();
        $ready   = collect();

        foreach ($devices as $device) {
            // Skip probing offline Node unnecessarily if already authenticated recently, OR always syncOrRevive safely
            $this->client->syncOrReviveDevice($device);
            $device->refresh();
            if ($device->status === 'authenticated') {
                $ready->push($device);
            }
        }

        return $ready;
    }

    private function runDailyBatch(WaWebDripCampaign $drip, Collection $devices, bool $force, array $result): array
    {
        $dailyLimit = max(1, (int) ($drip->messages_per_day ?: 50));
        $sentToday  = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->whereDate('sent_at', today())
            ->whereIn('status', ['sent', 'sent_partial', 'completed'])
            ->count();

        $remainingQuota = $force ? $dailyLimit : max(0, $dailyLimit - $sentToday);
        if ($remainingQuota <= 0) {
            $drip->update(['next_run_at' => now()->addHours(24)]);
            $result['reason'] = 'Daily message quota reached.';
            return $result;
        }

        $items = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->whereIn('status', ['pending', 'sent_partial'])
            ->where(function ($q) use ($force) {
                if (!$force) {
                    $q->whereNull('next_send_at')->orWhere('next_send_at', '<=', now());
                }
            })
            ->orderBy('id')
            ->take($remainingQuota)
            ->get();

        if ($items->isEmpty()) {
            $this->finalizeCampaignState($drip);
            return $result;
        }

        $templatesMap = $this->loadTemplatesMap($drip);
        $tplIds       = $this->resolveRotationTemplateIds($drip, $templatesMap);
        $deviceCount  = $devices->count();
        $delayMin     = max(1, (int) ($drip->delay_min ?: 5));
        $delayMax     = max($delayMin, (int) ($drip->delay_max ?: 15));
        $stoppedEarly = false;

        foreach ($items as $idx => $item) {
            // Check live mid-batch stop signal
            $isStopFlagged = (bool) WaWebDripCampaign::where('id', $drip->id)->value('stop_batch');
            if ($isStopFlagged) {
                $drip->update([
                    'stop_batch'   => false,
                    'status'       => 'paused',
                    'pause_reason' => 'Batch stopped manually by user.',
                ]);
                $result['paused'] = true;
                $result['reason'] = 'Stopped mid-batch.';
                $stoppedEarly     = true;
                break;
            }

            if ($idx > 0) {
                $this->pauseSeconds(random_int($delayMin, $delayMax));
            }

            /** @var WaDevice $device */
            $device   = $devices[$idx % $deviceCount];
            $vars     = [
                'name'  => $item->recipient_name ?: $item->recipient_phone,
                'phone' => $item->recipient_phone,
            ];
            $respMeta = is_array($item->response_meta) ? $item->response_meta : [];
            $respMeta['device_id'] = $device->id;

            // Step A: Primary Message (skip if sent_partial already delivered msg1)
            $msg1AlreadySent = $item->status === 'sent_partial' && ($respMeta['msg1_status'] ?? null) === 'sent';
            if (!$msg1AlreadySent) {
                try {
                    [$payload1, $usedTplId] = $this->buildPrimaryPayload($drip, $idx, $tplIds, $templatesMap, $vars);
                    $resp1                  = $this->client->sendMessage($device->session_id, $item->recipient_phone, $payload1);
                    $respMeta['msg1_status']      = 'sent';
                    $respMeta['msg1_error']       = null;
                    $respMeta['template_id']      = $usedTplId;
                    $respMeta['msg1_wa_id']       = $resp1['message']['key']['id'] ?? null;
                } catch (\Throwable $e) {
                    $errMsg                  = $e->getMessage();
                    $respMeta['msg1_status'] = 'failed';
                    $respMeta['msg1_error']  = $errMsg;
                    $item->update([
                        'status'        => 'failed',
                        'error_message' => $errMsg,
                        'response_meta' => $respMeta,
                    ]);
                    $result['failed']++;

                    if ($this->isBanOrRateLimit($errMsg)) {
                        $drip->update([
                            'status'       => 'paused',
                            'pause_reason' => 'Auto-paused for safety: ' . $errMsg,
                        ]);
                        $result['paused'] = true;
                        $result['reason'] = $errMsg;
                        $stoppedEarly     = true;
                        break;
                    }
                    continue;
                }
            }

            // Step B: Optional 2nd Follow-up Message
            if ($drip->has_second_message) {
                $this->pauseSeconds(random_int(2, 4));
                try {
                    $payload2                = $this->buildSecondaryPayload($drip, $templatesMap, $vars);
                    $resp2                   = $this->client->sendMessage($device->session_id, $item->recipient_phone, $payload2);
                    $respMeta['msg2_status'] = 'sent';
                    $respMeta['msg2_error']  = null;
                    $respMeta['msg2_wa_id']  = $resp2['message']['key']['id'] ?? null;

                    $item->update([
                        'status'        => 'sent',
                        'sent_at'       => now(),
                        'error_message' => null,
                        'response_meta' => $respMeta,
                    ]);
                    $result['sent']++;
                } catch (\Throwable $e) {
                    $errMsg                  = $e->getMessage();
                    $respMeta['msg2_status'] = 'failed';
                    $respMeta['msg2_error']  = $errMsg;

                    $item->update([
                        'status'        => 'sent_partial',
                        'sent_at'       => $item->sent_at ?? now(),
                        'error_message' => 'Follow-up Msg #2 failed: ' . $errMsg,
                        'response_meta' => $respMeta,
                    ]);
                    $result['partial']++;

                    if ($this->isBanOrRateLimit($errMsg)) {
                        $drip->update([
                            'status'       => 'paused',
                            'pause_reason' => 'Auto-paused on Msg #2: ' . $errMsg,
                        ]);
                        $result['paused'] = true;
                        $result['reason'] = $errMsg;
                        $stoppedEarly     = true;
                        break;
                    }
                }
            } else {
                $item->update([
                    'status'        => 'sent',
                    'sent_at'       => now(),
                    'error_message' => null,
                    'response_meta' => $respMeta,
                ]);
                $result['sent']++;
            }
        }

        if (!$stoppedEarly) {
            $this->finalizeCampaignState($drip, true);
        }

        return $result;
    }

    private function runSequenceBatch(WaWebDripCampaign $drip, Collection $devices, bool $force, array $result): array
    {
        $steps       = array_values((array) ($drip->steps_json ?? []));
        $deviceCount = $devices->count();
        $delayMin    = max(1, (int) ($drip->delay_min ?: 5));
        $delayMax    = max($delayMin, (int) ($drip->delay_max ?: 15));
        $dailyLimit  = max(1, (int) ($drip->messages_per_day ?: 50));

        $items = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->where('status', 'pending')
            ->where(function ($q) use ($force) {
                if (!$force) {
                    $q->whereNull('next_send_at')->orWhere('next_send_at', '<=', now());
                }
            })
            ->orderBy('id')
            ->take($dailyLimit)
            ->get();

        if ($items->isEmpty()) {
            $this->finalizeCampaignState($drip);
            return $result;
        }

        $templatesMap = WaWebTemplate::where('user_id', $drip->user_id)->get()->keyBy('id');
        $stoppedEarly = false;

        foreach ($items as $idx => $item) {
            $isStopFlagged = (bool) WaWebDripCampaign::where('id', $drip->id)->value('stop_batch');
            if ($isStopFlagged) {
                $drip->update([
                    'stop_batch'   => false,
                    'status'       => 'paused',
                    'pause_reason' => 'Sequence stopped manually by user.',
                ]);
                $result['paused'] = true;
                $stoppedEarly     = true;
                break;
            }

            $stepIndex = (int) $item->current_step;
            if (!isset($steps[$stepIndex])) {
                $item->update(['status' => 'completed']);
                continue;
            }

            if ($idx > 0) {
                $this->pauseSeconds(random_int($delayMin, $delayMax));
            }

            $step   = $steps[$stepIndex];
            $device = $devices[$idx % $deviceCount];
            $vars   = [
                'name'  => $item->recipient_name ?: $item->recipient_phone,
                'phone' => $item->recipient_phone,
            ];

            try {
                if (!empty($step['template_id']) && isset($templatesMap[(int) $step['template_id']])) {
                    $payload = TemplatePayloadBuilder::fromTemplate($templatesMap[(int) $step['template_id']], $vars);
                } else {
                    $text    = TemplatePayloadBuilder::replaceShortcodes((string) ($step['message'] ?? ''), $vars);
                    $payload = BaileysClient::formatMessagePayload('text', $text);
                }

                $this->client->sendMessage($device->session_id, $item->recipient_phone, $payload);

                $respMeta                    = is_array($item->response_meta) ? $item->response_meta : [];
                $respMeta["step_{$stepIndex}"] = 'sent';
                $respMeta['device_id']       = $device->id;

                $nextStep = $stepIndex + 1;
                if (isset($steps[$nextStep])) {
                    $item->update([
                        'current_step'  => $nextStep,
                        'next_send_at'  => now()->addHours(max(1, (int) ($steps[$nextStep]['delay_hours'] ?? 24))),
                        'sent_at'       => now(),
                        'error_message' => null,
                        'response_meta' => $respMeta,
                    ]);
                } else {
                    $item->update([
                        'current_step'  => $nextStep,
                        'status'        => 'completed',
                        'sent_at'       => now(),
                        'error_message' => null,
                        'response_meta' => $respMeta,
                    ]);
                }
                $result['sent']++;
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
                $item->update([
                    'status'        => 'failed',
                    'error_message' => $errMsg,
                ]);
                $result['failed']++;

                if ($this->isBanOrRateLimit($errMsg)) {
                    $drip->update([
                        'status'       => 'paused',
                        'pause_reason' => 'Auto-paused on sequence step: ' . $errMsg,
                    ]);
                    $result['paused'] = true;
                    $result['reason'] = $errMsg;
                    $stoppedEarly     = true;
                    break;
                }
            }
        }

        if (!$stoppedEarly) {
            $hasRemaining = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
                ->where('status', 'pending')
                ->exists();
            if (!$hasRemaining) {
                $drip->update(['status' => 'completed', 'next_run_at' => now()]);
            } else {
                $drip->update(['next_run_at' => now()->addMinutes(5)]);
            }
        }

        return $result;
    }

    private function finalizeCampaignState(WaWebDripCampaign $drip, bool $ranDailyBatch = false): void
    {
        $hasRemaining = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->whereIn('status', ['pending', 'sent_partial'])
            ->exists();

        if (!$hasRemaining) {
            $drip->update(['status' => 'completed', 'next_run_at' => now()]);
            return;
        }

        $drip->update([
            'next_run_at' => $ranDailyBatch ? now()->addHours(24) : now()->addMinutes(5),
        ]);
    }

    private function loadTemplatesMap(WaWebDripCampaign $drip): Collection
    {
        $ids = array_filter(array_unique(array_merge(
            [$drip->template_id, $drip->second_template_id],
            is_array($drip->template_ids) ? $drip->template_ids : []
        )));

        if ($ids === []) {
            return collect();
        }

        return WaWebTemplate::where('user_id', $drip->user_id)->whereIn('id', $ids)->get()->keyBy('id');
    }

    private function resolveRotationTemplateIds(WaWebDripCampaign $drip, Collection $templatesMap): array
    {
        $raw = is_array($drip->template_ids) ? $drip->template_ids : [];
        $valid = [];
        foreach ($raw as $id) {
            if ($templatesMap->has((int) $id)) {
                $valid[] = (int) $id;
            }
        }
        if ($valid === [] && $drip->template_id && $templatesMap->has((int) $drip->template_id)) {
            $valid[] = (int) $drip->template_id;
        }

        return $valid;
    }

    private function buildPrimaryPayload(
        WaWebDripCampaign $drip,
        int $idx,
        array $tplIds,
        Collection $templatesMap,
        array $vars
    ): array {
        $msgType = $drip->message_type ?: 'text';

        if ($msgType === 'template_rotation' && count($tplIds) > 0) {
            $chosenId = $tplIds[$idx % count($tplIds)];
            return [TemplatePayloadBuilder::fromTemplate($templatesMap[$chosenId], $vars), $chosenId];
        }

        if ($msgType === 'template' && $drip->template_id && $templatesMap->has((int) $drip->template_id)) {
            return [TemplatePayloadBuilder::fromTemplate($templatesMap[(int) $drip->template_id], $vars), (int) $drip->template_id];
        }

        $meta = is_array($drip->meta) ? $drip->meta : [];
        return [TemplatePayloadBuilder::buildBaileysPayload($msgType, $meta, $vars), null];
    }

    private function buildSecondaryPayload(WaWebDripCampaign $drip, Collection $templatesMap, array $vars): array
    {
        $secType = $drip->second_message_type ?: 'text';

        if ($secType === 'template' && $drip->second_template_id && $templatesMap->has((int) $drip->second_template_id)) {
            return TemplatePayloadBuilder::fromTemplate($templatesMap[(int) $drip->second_template_id], $vars);
        }

        $secMeta = is_array($drip->second_meta) ? $drip->second_meta : [];
        return TemplatePayloadBuilder::buildBaileysPayload($secType, $secMeta, $vars);
    }

    public function isBanOrRateLimit(string $message): bool
    {
        $lower = strtolower($message);
        foreach (self::BAN_INDICATORS as $indicator) {
            if (str_contains($lower, $indicator)) {
                return true;
            }
        }
        return false;
    }

    private function pauseSeconds(int $seconds): void
    {
        if (self::$skipDelayForTests || $seconds <= 0) {
            return;
        }
        sleep($seconds);
    }
}
