<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebMessage extends Model
{
    protected $table   = 'wa-web-messages';
    protected $guarded = ['id'];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function chat()
    {
        return $this->belongsTo(WaWebChat::class, 'wa_web_chat_id');
    }
}
