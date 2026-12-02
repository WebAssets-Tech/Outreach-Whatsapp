<?php

namespace App\Models;

use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAiCredential;
use Illuminate\Database\Eloquent\Model;

/**
 * Fine-tuned AI persona bot for WhatsApp Web with user-configured AI provider credentials,
 * personality traits, temperature tuning, and multi-turn context memory.
 */
class AiBot extends Model
{
    protected $table   = 'ai_bots';
    protected $guarded = ['id'];

    protected $casts = [
        'temperature'          => 'float',
        'max_tokens'           => 'integer',
        'context_memory_limit' => 'integer',
        'personality_traits'   => 'array',
        'custom_headers'       => 'array',
        'is_default'           => 'boolean',
        'status'               => 'boolean',
        'total_replies'        => 'integer',
    ];

    public const TONES = [
        'friendly'     => 'Friendly & Warm',
        'professional' => 'Professional & Formal',
        'persuasive'   => 'Sales & Persuasive',
        'concise'      => 'Direct & Concise',
        'empathetic'   => 'Empathetic Support',
        'technical'    => 'Technical Expert',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function waDevice()
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function credential()
    {
        return $this->belongsTo(WaWebAiCredential::class, 'ai_credential_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    /**
     * Resolve effective provider, API key, model, endpoint URL, and headers for this bot.
     *
     * @return array{provider: string, api_key: string, model: string, base_url: string, custom_headers: array<string, string>}
     */
    public function resolveRuntimeConfig(): array
    {
        $cred = null;
        if ($this->ai_credential_id) {
            $cred = WaWebAiCredential::where('user_id', $this->user_id)->find($this->ai_credential_id);
        }

        $provider = $cred?->provider ?: ($this->provider ?: 'openai');
        if ($provider === 'default') {
            $provider = 'openai';
        }

        if (!$cred && trim((string) $this->api_key) === '') {
            $cred = WaWebAiCredential::where('user_id', $this->user_id)
                ->where('provider', $provider)
                ->active()
                ->latest('id')
                ->first();
        }

        $meta = WaWebAiCredential::PROVIDERS[$provider] ?? WaWebAiCredential::PROVIDERS['openai'];

        $apiKey  = trim((string) ($this->api_key ?: ($cred?->api_key ?? '')));
        $model   = trim((string) ($this->model ?: ($cred?->default_model ?? $meta['default_model'])));
        $baseUrl = trim((string) ($this->base_url ?: ($cred?->base_url ?? $meta['default_url'])));
        $headers = array_merge(
            is_array($cred?->custom_headers) ? $cred->custom_headers : [],
            is_array($this->custom_headers) ? $this->custom_headers : []
        );

        return [
            'provider'       => $provider,
            'api_key'        => $apiKey,
            'model'          => $model !== '' ? $model : $meta['default_model'],
            'base_url'       => $baseUrl !== '' ? $baseUrl : $meta['default_url'],
            'custom_headers' => $headers,
        ];
    }

    /**
     * Compose the full system instruction strictly from core prompt, role, tone, and traits.
     */
    public function buildSystemInstruction(): string
    {
        $traits = $this->personality_traits ?? [];
        $lines  = [
            'Follow the instructions below strictly. Do not invent a company name, services, pricing, or details that are not stated in these instructions.',
            "\nCore Knowledge & Instructions:\n" . trim((string) $this->system_prompt),
        ];

        if ($this->role) {
            $lines[] = "Role: {$this->role}.";
        }

        $toneLabel = self::TONES[$this->tone] ?? ucfirst((string) $this->tone);
        $lines[]   = "Tone & Voice: {$toneLabel}.";

        if (!empty($traits['language']) && strtolower($traits['language']) !== 'auto') {
            $lines[] = "Preferred Reply Language: {$traits['language']}.";
        } else {
            $lines[] = 'Language: Reply in the same language the customer uses.';
        }

        if (!empty($traits['emoji_usage'])) {
            $lines[] = "Emoji Usage: {$traits['emoji_usage']}.";
        }

        if (!empty($traits['response_style'])) {
            $lines[] = "Response Style: {$traits['response_style']}.";
        }

        if (!empty($traits['guardrails'])) {
            $lines[] = 'Strict Guardrails: ' . trim((string) $traits['guardrails']);
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<int, string>
     */
    public function getHandoffKeywordList(): array
    {
        return self::parseKeywordCsv($this->handoff_keywords);
    }

    /**
     * @return array<int, string>
     */
    public function getTriggerKeywordList(): array
    {
        return self::parseKeywordCsv($this->trigger_keywords);
    }

    /**
     * @return array<int, string>
     */
    private static function parseKeywordCsv(?string $raw): array
    {
        if (!$raw) {
            return [];
        }

        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];

        return array_values(array_filter(array_map(
            fn ($item) => mb_strtolower(trim((string) $item)),
            $parts
        )));
    }
}
