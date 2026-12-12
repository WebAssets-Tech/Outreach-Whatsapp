<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebTemplate extends Model
{
    protected $table   = 'wa-web-templates';
    protected $guarded = ['id'];

    protected $casts = [
        'variables' => 'array',
        'meta'      => 'array',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Normalize structured meta across legacy (body/media_path only) and Phase 1+ templates.
     */
    public function resolvedMeta(): array
    {
        $meta = is_array($this->meta) ? $this->meta : [];

        if ($this->type === 'text' && !array_key_exists('body', $meta)) {
            $meta['body'] = (string) $this->body;
        }
        if (in_array($this->type, ['image', 'video', 'document'], true) && !array_key_exists('caption', $meta)) {
            $meta['caption'] = (string) $this->body;
        }
        if (in_array($this->type, ['image', 'video', 'audio', 'document'], true) && empty($meta['media_path']) && $this->media_path) {
            $meta['media_path'] = $this->media_path;
        }
        if (!empty($meta['media_path'])) {
            $meta['media_url'] = \App\Services\WaWeb\MediaStorage::toUrl($meta['media_path']);
        }
        if ($this->type === 'document' && empty($meta['document_name']) && !empty($meta['media_path'])) {
            $meta['document_name'] = basename($meta['media_path']);
        }

        return $meta;
    }

    public function getMediaUrlAttribute(): ?string
    {
        $meta = $this->resolvedMeta();
        return $meta['media_url'] ?? null;
    }
}
