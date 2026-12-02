<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebDripCampaign extends Model
{
    protected $table   = 'wa-web-drip-campaigns';
    protected $guarded = ['id'];

    protected $casts = [
        'steps_json'   => 'array',
        'template_ids' => 'array',
        'stop_batch'   => 'boolean',
        'next_run_at'  => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function items()
    {
        return $this->hasMany(WaWebDripItem::class, 'wa_web_drip_campaign_id');
    }
}
