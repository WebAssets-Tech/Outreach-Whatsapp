<?php

namespace App\Models\WaWeb;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * User-owned AI provider credentials for WhatsApp Web Persona Bots.
 */
class WaWebAiCredential extends Model
{
    protected $table   = 'wa_web_ai_credentials';
    protected $guarded = ['id'];

    protected $casts = [
        'custom_headers' => 'array',
        'status'         => 'boolean',
    ];

    public const PROVIDERS = [
        'openai' => [
            'label'         => 'OpenAI (ChatGPT)',
            'default_url'   => 'https://api.openai.com/v1/chat/completions',
            'default_model' => 'gpt-4o-mini',
            'model_hint'    => 'gpt-4o-mini, gpt-4o, gpt-4.1-mini',
            'requires_url'  => false,
            'key_optional'  => false,
        ],
        'groq' => [
            'label'         => 'Groq',
            'default_url'   => 'https://api.groq.com/openai/v1/chat/completions',
            'default_model' => 'llama-3.3-70b-versatile',
            'model_hint'    => 'llama-3.3-70b-versatile, llama-3.1-8b-instant, mixtral-8x7b-32768',
            'requires_url'  => false,
            'key_optional'  => false,
        ],
        'openrouter' => [
            'label'         => 'OpenRouter',
            'default_url'   => 'https://openrouter.ai/api/v1/chat/completions',
            'default_model' => 'openai/gpt-4o-mini',
            'model_hint'    => 'openai/gpt-4o-mini, anthropic/claude-3.5-sonnet, google/gemini-2.0-flash-001',
            'requires_url'  => false,
            'key_optional'  => false,
        ],
        'gemini' => [
            'label'         => 'Google Gemini',
            'default_url'   => 'https://generativelanguage.googleapis.com/v1beta',
            'default_model' => 'gemini-2.5-flash',
            'model_hint'    => 'gemini-2.5-flash, gemini-2.0-flash, gemini-1.5-pro',
            'requires_url'  => false,
            'key_optional'  => false,
        ],
        'anthropic' => [
            'label'         => 'Anthropic (Claude)',
            'default_url'   => 'https://api.anthropic.com/v1/messages',
            'default_model' => 'claude-3-5-haiku-latest',
            'model_hint'    => 'claude-3-5-haiku-latest, claude-sonnet-4-20250514',
            'requires_url'  => false,
            'key_optional'  => false,
        ],
        'custom' => [
            'label'         => 'Custom OpenAI-Compatible API',
            'default_url'   => '',
            'default_model' => 'custom-model',
            'model_hint'    => 'Together, DeepSeek, Mistral, Ollama, vLLM, or custom endpoint model',
            'requires_url'  => true,
            'key_optional'  => true,
        ],
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', true);
    }

    public static function providerLabel(string $provider): string
    {
        return self::PROVIDERS[$provider]['label'] ?? ucfirst($provider);
    }

    public function maskedKey(): string
    {
        $raw = trim((string) $this->api_key);
        if ($raw === '') {
            return __('No Key');
        }
        $len = strlen($raw);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($raw, 0, 4) . '...' . substr($raw, -4);
    }
}
