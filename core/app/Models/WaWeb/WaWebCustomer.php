<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebCustomer extends Model
{
    protected $table   = 'wa-web-customers';
    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function groups()
    {
        return $this->belongsToMany(WaWebGroup::class, 'wa-web-customer-group', 'wa_web_customer_id', 'wa_web_group_id');
    }
}
