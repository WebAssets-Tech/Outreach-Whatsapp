<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebQuickReply extends Model
{
    protected $table   = 'wa-web-quick-replies';
    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }
}
