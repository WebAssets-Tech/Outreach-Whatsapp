<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebChat extends Model
{
    protected $table   = 'wa-web-chats';
    protected $guarded = ['id'];

    protected $casts = [
        'is_group'        => 'boolean',
        'last_message_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function messages()
    {
        return $this->hasMany(WaWebMessage::class, 'wa_web_chat_id');
    }

    public function lastMessage()
    {
        return $this->hasOne(WaWebMessage::class, 'wa_web_chat_id')->latestOfMany();
    }
}
