<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebScrapedLead extends Model
{
    protected $table   = 'wa-web-scraped-leads';
    protected $guarded = ['id'];

    protected $casts = [
        'raw_json' => 'array',
        'rating'   => 'float',
    ];

    public function campaign()
    {
        return $this->belongsTo(WaWebScrapeCampaign::class, 'wa_web_scrape_campaign_id');
    }
}
