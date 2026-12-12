<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebScrapeCampaign extends Model
{
    protected $table   = 'wa-web-scrape-campaigns';
    protected $guarded = ['id'];

    public function leads()
    {
        return $this->hasMany(WaWebScrapedLead::class, 'wa_web_scrape_campaign_id');
    }
}
