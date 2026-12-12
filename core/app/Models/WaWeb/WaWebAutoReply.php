<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebAutoReply extends Model
{
    protected $table   = 'wa-web-auto-replies';
    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'keywords'  => 'array',
        'meta'      => 'array',
    ];

    public function device()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function template()
    {
        return $this->belongsTo(WaWebTemplate::class, 'template_id');
    }

    public function resolvedKeywords(): array
    {
        $list = is_array($this->keywords) ? $this->keywords : [];
        if ($list === [] && $this->keyword) {
            $list = [$this->keyword];
        }
        return array_values(array_unique(array_filter(array_map('trim', $list), fn ($v) => $v !== '')));
    }
}
