<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebCampaign extends Model
{
    protected $table   = 'wa-web-campaigns';
    protected $guarded = ['id'];

    protected $casts = [
        'scheduled_at'  => 'datetime',
        'last_run_at'   => 'datetime',
        'meta'          => 'array',
        'is_processing' => 'boolean',
    ];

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

    public function items()
    {
        return $this->hasMany(WaWebCampaignItem::class, 'wa_web_campaign_id');
    }
}
