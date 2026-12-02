<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

/**
 * Single phone number entry belonging to a bulk WhatsApp number validation job.
 */
class WaWebNumberCheckItem extends Model
{
    protected $table   = 'wa-web-number-check-items';
    protected $guarded = ['id'];

    protected $casts = [
        'is_registered' => 'boolean',
        'checked_at'    => 'datetime',
    ];

    public function numberCheck()
    {
        return $this->belongsTo(WaWebNumberCheck::class, 'wa_web_number_check_id');
    }
}
