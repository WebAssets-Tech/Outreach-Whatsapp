<?php

namespace App\Services\WaWeb;

use App\Models\WaWeb\WaWebNumberCheck;
use App\Models\WaWeb\WaWebNumberCheckItem;

/**
 * Executes chunked WhatsApp number validation scans against BaileysClient.
 */
class NumberCheckRunner
{
    /**
     * Process up to $batchSize pending items for a scan job and sync aggregate counters.
     */
    public function processBatch(WaWebNumberCheck $check, int $batchSize = 25): WaWebNumberCheck
    {
        $check->refresh();
        $device = $check->device;

        if (!$device || !$device->isAuthenticated()) {
            $check->update([
                'status'        => 'failed',
                'error_message' => 'Connected WhatsApp device is offline or disconnected.',
            ]);
            return $check->fresh();
        }

        $pendingItems = WaWebNumberCheckItem::where('wa_web_number_check_id', $check->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit($batchSize)
            ->get();

        if ($pendingItems->isEmpty()) {
            return $this->syncCounters($check);
        }

        $check->update([
            'status'        => 'processing',
            'error_message' => null,
        ]);

        try {
            $client  = new BaileysClient();
            $results = $client->checkManyOnWhatsApp(
                $device->session_id,
                $pendingItems->pluck('phone')->all()
            );

            $now = now();
            foreach ($pendingItems as $item) {
                $match  = $results[$item->phone] ?? null;
                $exists = (bool) ($match['exists'] ?? false);

                $item->update([
                    'is_registered' => $exists,
                    'jid'           => $match['jid'] ?? null,
                    'status'        => $exists ? 'valid' : 'invalid',
                    'error_message' => null,
                    'checked_at'    => $now,
                ]);
            }
        } catch (\Throwable $e) {
            $check->update([
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            return $this->syncCounters($check, true);
        }

        return $this->syncCounters($check);
    }

    /**
     * Recompute checked/valid/invalid counters directly from item rows to prevent drift.
     */
    public function syncCounters(WaWebNumberCheck $check, bool $preserveFailed = false): WaWebNumberCheck
    {
        $counts = WaWebNumberCheckItem::where('wa_web_number_check_id', $check->id)
            ->selectRaw("
                COUNT(*) as total_cnt,
                SUM(CASE WHEN status IN ('valid', 'invalid', 'failed') THEN 1 ELSE 0 END) as checked_cnt,
                SUM(CASE WHEN status = 'valid' THEN 1 ELSE 0 END) as valid_cnt,
                SUM(CASE WHEN status = 'invalid' THEN 1 ELSE 0 END) as invalid_cnt,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_cnt
            ")
            ->first();

        $total   = (int) ($counts->total_cnt ?? 0);
        $checked = (int) ($counts->checked_cnt ?? 0);
        $valid   = (int) ($counts->valid_cnt ?? 0);
        $invalid = (int) ($counts->invalid_cnt ?? 0);
        $pending = (int) ($counts->pending_cnt ?? 0);

        $status      = $check->status;
        $completedAt = $check->completed_at;

        if ($pending === 0) {
            $status      = $preserveFailed ? 'failed' : 'completed';
            $completedAt = $completedAt ?? now();
        } elseif (!$preserveFailed) {
            $status = $checked > 0 ? 'processing' : 'pending';
        }

        $check->update([
            'total_count'   => $total,
            'checked_count' => $checked,
            'valid_count'   => $valid,
            'invalid_count' => $invalid,
            'status'        => $status,
            'completed_at'  => $completedAt,
        ]);

        return $check->fresh();
    }
}
