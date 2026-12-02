<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebCampaignItem extends Model
{
    protected $table   = 'wa-web-campaign-items';
    protected $guarded = ['id'];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function campaign()
    {
        return $this->belongsTo(WaWebCampaign::class, 'wa_web_campaign_id');
    }
}
