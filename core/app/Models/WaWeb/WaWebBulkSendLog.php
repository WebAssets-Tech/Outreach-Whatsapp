<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebBulkSendLog extends Model
{
    protected $table   = 'wa-web-bulk-send-logs';
    protected $guarded = ['id'];

    protected $casts = [
        'payload'      => 'array',
        'device_ids'   => 'array',
        'meta'         => 'array',
        'results_json' => 'array',
    ];

    public function template()
    {
        return $this->belongsTo(WaWebTemplate::class, 'template_id');
    }

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }
}
