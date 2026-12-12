<?php

namespace App\Models\WaWeb;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class WaWebDripCampaign extends Model
{
    protected $table   = 'wa-web-drip-campaigns';
    protected $guarded = ['id'];

    protected $casts = [
        'steps_json'         => 'array',
        'template_ids'       => 'array',
        'device_ids'         => 'array',
        'meta'               => 'array',
        'second_meta'        => 'array',
        'is_device_rotation' => 'boolean',
        'has_second_message' => 'boolean',
        'stop_batch'         => 'boolean',
        'is_processing'      => 'boolean',
        'next_run_at'        => 'datetime',
        'last_run_at'        => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function group()
    {
        return $this->belongsTo(WaWebGroup::class, 'wa_web_group_id');
    }

    public function template()
    {
        return $this->belongsTo(WaWebTemplate::class, 'template_id');
    }

    public function secondTemplate()
    {
        return $this->belongsTo(WaWebTemplate::class, 'second_template_id');
    }

    public function items()
    {
        return $this->hasMany(WaWebDripItem::class, 'wa_web_drip_campaign_id');
    }

    public function isLockStale(int $minutes = 30): bool
    {
        if (!$this->is_processing) {
            return false;
        }
        if (!$this->last_run_at) {
            return true;
        }
        return $this->last_run_at->lte(now()->subMinutes($minutes));
    }

    public function getProgressStats(): array
    {
        $total     = $this->items()->count();
        $sent      = $this->items()->whereIn('status', ['sent', 'completed'])->count();
        $partial   = $this->items()->where('status', 'sent_partial')->count();
        $failed    = $this->items()->where('status', 'failed')->count();
        $pending   = $this->items()->where('status', 'pending')->count();
        $sentToday = $this->items()
            ->whereDate('sent_at', today())
            ->whereIn('status', ['sent', 'sent_partial', 'completed'])
            ->count();

        $doneCount = $sent + $partial + $failed;
        $percent   = $total > 0 ? (int) min(100, round(($doneCount / $total) * 100)) : 0;

        return [
            'total'            => $total,
            'sent'             => $sent,
            'partial'          => $partial,
            'failed'           => $failed,
            'pending'          => $pending,
            'sent_today'       => $sentToday,
            'messages_per_day' => (int) ($this->messages_per_day ?: 50),
            'progress_percent' => $percent,
        ];
    }
}
