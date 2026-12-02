<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebTemplate extends Model
{
    protected $table   = 'wa-web-templates';
    protected $guarded = ['id'];

    protected $casts = [
        'variables' => 'array',
    ];
}
