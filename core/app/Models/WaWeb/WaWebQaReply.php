<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebQaReply extends Model
{
    protected $table   = 'wa-web-qa-replies';
    protected $guarded = ['id'];

    protected $casts = [
        'meta'      => 'array',
        'is_active' => 'boolean',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function template()
    {
        return $this->belongsTo(WaWebTemplate::class, 'template_id');
    }
}
