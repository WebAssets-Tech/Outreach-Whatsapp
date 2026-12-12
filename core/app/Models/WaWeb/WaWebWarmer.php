<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebWarmer extends Model
{
    protected $table   = 'wa-web-warmers';
    protected $guarded = ['id'];

    protected $casts = [
        'device_ids'    => 'array',
        'messages_json' => 'array',
        'dataset'       => 'array',
        'is_active'     => 'boolean',
        'last_run_at'   => 'datetime',
    ];

    public function logs()
    {
        return $this->hasMany(WaWebWarmerLog::class, 'wa_web_warmer_id');
    }
}
