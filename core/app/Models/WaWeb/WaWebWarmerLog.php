<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebWarmerLog extends Model
{
    protected $table   = 'wa-web-warmer-logs';
    protected $guarded = ['id'];

    public function warmer()
    {
        return $this->belongsTo(WaWebWarmer::class, 'wa_web_warmer_id');
    }

    public function senderDevice()
    {
        return $this->belongsTo(WaDevice::class, 'sender_device_id');
    }

    public function receiverDevice()
    {
        return $this->belongsTo(WaDevice::class, 'receiver_device_id');
    }
}
