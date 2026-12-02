<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebDripItem extends Model
{
    protected $table   = 'wa-web-drip-items';
    protected $guarded = ['id'];

    protected $casts = [
        'next_send_at' => 'datetime',
    ];

    public function dripCampaign()
    {
        return $this->belongsTo(WaWebDripCampaign::class, 'wa_web_drip_campaign_id');
    }
}
