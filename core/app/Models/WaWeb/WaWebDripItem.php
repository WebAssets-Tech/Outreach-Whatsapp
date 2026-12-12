<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebDripItem extends Model
{
    protected $table   = 'wa-web-drip-items';
    protected $guarded = ['id'];

    protected $casts = [
        'response_meta' => 'array',
        'next_send_at'  => 'datetime',
        'sent_at'       => 'datetime',
    ];

    public function campaign()
    {
        return $this->belongsTo(WaWebDripCampaign::class, 'wa_web_drip_campaign_id');
    }
}
