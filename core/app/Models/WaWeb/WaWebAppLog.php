<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebAppLog extends Model
{
    protected $table   = 'wa-web-app-logs';
    protected $guarded = ['id'];

    public function app()
    {
        return $this->belongsTo(WaWebApp::class, 'wa_web_app_id');
    }
}
