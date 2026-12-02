<?php

namespace App\Models\WaWeb;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Persistent bulk WhatsApp number validation scan job.
 */
class WaWebNumberCheck extends Model
{
    protected $table   = 'wa-web-number-checks';
    protected $guarded = ['id'];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function items()
    {
        return $this->hasMany(WaWebNumberCheckItem::class, 'wa_web_number_check_id');
    }
}
