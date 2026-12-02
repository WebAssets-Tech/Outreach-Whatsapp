<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebCampaign extends Model
{
    protected $table   = 'wa-web-campaigns';
    protected $guarded = ['id'];

    protected $casts = [
        'scheduled_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function items()
    {
        return $this->hasMany(WaWebCampaignItem::class, 'wa_web_campaign_id');
    }
}
