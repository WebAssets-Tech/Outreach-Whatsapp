<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebApp extends Model
{
    protected $table   = 'wa-web-apps';
    protected $guarded = ['id'];

    protected $casts = [
        'status' => 'boolean',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function logs()
    {
        return $this->hasMany(WaWebAppLog::class, 'wa_web_app_id');
    }
}
