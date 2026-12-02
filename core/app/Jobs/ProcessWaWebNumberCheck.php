<?php

namespace App\Jobs;

use App\Models\WaWeb\WaWebNumberCheck;
use App\Services\WaWeb\NumberCheckRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Background queue job that processes a bulk WhatsApp number validation scan in chunks.
 */
class ProcessWaWebNumberCheck implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries   = 3;

    public function __construct(public int $numberCheckId)
    {
    }

    public function handle(NumberCheckRunner $runner): void
    {
        $check = WaWebNumberCheck::with('device')->find($this->numberCheckId);
        if (!$check) {
            return;
        }

        $maxIterations = 40;
        for ($i = 0; $i < $maxIterations; $i++) {
            $check = $runner->processBatch($check, 25);

            if (in_array($check->status, ['completed', 'failed'], true)) {
                break;
            }
        }
    }
}
