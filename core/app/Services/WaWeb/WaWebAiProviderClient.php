<?php

namespace App\Services\WaWeb;

use App\Models\WaWeb\WaWebAiCredential;
use Exception;
use Illuminate\Support\Facades\Http;

/**
 * Multi-provider AI client exclusively for WhatsApp Web Persona Bots.
 * Supports OpenAI, Groq, OpenRouter, Google Gemini, Anthropic Claude, and Custom OpenAI-compatible endpoints.
 */
class WaWebAiProviderClient
{
    /**
     * Generate a multi-turn response using the user-supplied provider configuration.
     *
     * @param  array{provider: string, api_key: string, model: string, base_url: string, custom_headers?: array<string, string>} $config
     * @param  array<int, array{role: string, content: string}> $history
     * @param  array{temperature?: float, max_tokens?: int} $options
     * @return array{success: bool, response: string}
     */
    public function generateChatReply(array $config, string $systemPrompt, array $history, string $userMessage, array $options = []): array
    {
        $provider = strtolower(trim((string) ($config['provider'] ?? 'openai')));
        $meta     = WaWebAiCredential::PROVIDERS[$provider] ?? WaWebAiCredential::PROVIDERS['openai'];

        $apiKey        = trim((string) ($config['api_key'] ?? ''));
        $model         = trim((string) ($config['model'] ?? '')) ?: $meta['default_model'];
        $baseUrl       = trim((string) ($config['base_url'] ?? '')) ?: $meta['default_url'];
        $customHeaders = is_array($config['custom_headers'] ?? null) ? $config['custom_headers'] : [];
        $temperature   = isset($options['temperature']) ? (float) $options['temperature'] : 0.7;
        $maxTokens     = !empty($options['max_tokens']) ? max(32, (int) $options['max_tokens']) : 512;

        try {
            if (empty($meta['key_optional']) && $apiKey === '') {
                throw new Exception("API key is required for {$meta['label']}.");
            }

            if ($provider === 'custom' && $baseUrl === '') {
                throw new Exception('Endpoint URL is required for Custom API provider.');
            }

            if ($provider === 'gemini') {
                return $this->callGemini($baseUrl, $apiKey, $model, $systemPrompt, $history, $userMessage, $temperature, $maxTokens, $customHeaders);
            }

            if ($provider === 'anthropic') {
                return $this->callAnthropic($baseUrl, $apiKey, $model, $systemPrompt, $history, $userMessage, $temperature, $maxTokens, $customHeaders);
            }

            return $this->callOpenAiCompatible(
                $provider,
                $baseUrl,
                $apiKey,
                $model,
                $systemPrompt,
                $history,
                $userMessage,
                $temperature,
                $maxTokens,
                $customHeaders
            );
        } catch (\Throwable $e) {
            return [
                'success'  => false,
                'response' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send a lightweight health ping to verify a user's API key, endpoint URL, and model.
     *
     * @param  array{provider: string, api_key: string, model: string, base_url: string, custom_headers?: array<string, string>} $config
     * @return array{success: bool, message: string, reply?: ?string}
     */
    public function testConnection(array $config): array
    {
        $res = $this->generateChatReply(
            $config,
            'You are a connectivity test assistant. Reply briefly.',
            [],
            'Reply with the word Connected.',
            ['temperature' => 0.1, 'max_tokens' => 32]
        );

        if ($res['success']) {
            return [
                'success' => true,
                'message' => 'Connection verified successfully.',
                'reply'   => $res['response'],
            ];
        }

        return [
            'success' => false,
            'message' => $res['response'] ?: 'Connection test failed.',
            'reply'   => null,
        ];
    }

    private function callOpenAiCompatible(
        string $provider,
        string $baseUrl,
        string $apiKey,
        string $model,
        string $systemPrompt,
        array $history,
        string $userMessage,
        float $temperature,
        int $maxTokens,
        array $customHeaders
    ): array {
        $endpoint = $this->normalizeOpenAiUrl($baseUrl);

        $messages = [
            ['role' => 'system', 'content' => strip_tags($systemPrompt)],
        ];

        foreach ($history as $turn) {
            $role    = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim(strip_tags((string) ($turn['content'] ?? '')));
            if ($content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }

        $messages[] = ['role' => 'user', 'content' => strip_tags($userMessage)];

        $headers = array_merge(['Accept' => 'application/json'], $customHeaders);
        if ($apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }
        if ($provider === 'openrouter') {
            $headers += [
                'HTTP-Referer' => (string) config('app.url', 'http://localhost'),
                'X-Title'      => (string) config('app.name', 'OutReach'),
            ];
        }

        $payload = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
        ];

        $response = Http::timeout(35)->withHeaders($headers)->post($endpoint, $payload);
        $data     = $response->json();

        if (!is_array($data)) {
            throw new Exception("Unexpected non-JSON response (HTTP {$response->status()}) from {$endpoint}.");
        }

        if (isset($data['error'])) {
            $errMsg = is_array($data['error'])
                ? ($data['error']['message'] ?? json_encode($data['error']))
                : (string) $data['error'];
            if ($provider === 'openrouter' && stripos($errMsg, 'Missing Authentication header') !== false && !str_starts_with($apiKey, 'sk-or-')) {
                $errMsg .= ' — OpenRouter API keys must start with "sk-or-v1-". Please check that you copied the full key.';
            }
            throw new Exception($errMsg);
        }

        $content = $data['choices'][0]['message']['content'] ?? ($data['choices'][0]['text'] ?? null);
        if (is_array($content)) {
            $content = collect($content)
                ->map(fn ($part) => is_array($part) ? ($part['text'] ?? '') : (string) $part)
                ->implode('');
        }

        $reply = trim((string) $content);
        if ($reply === '') {
            throw new Exception('AI provider returned an empty response.');
        }

        return ['success' => true, 'response' => $reply];
    }

    private function callGemini(
        string $baseUrl,
        string $apiKey,
        string $model,
        string $systemPrompt,
        array $history,
        string $userMessage,
        float $temperature,
        int $maxTokens,
        array $customHeaders
    ): array {
        $base     = rtrim($baseUrl, '/');
        $cleanMdl = preg_replace('/^models\//', '', $model);
        $endpoint = str_contains($base, ':generateContent')
            ? $base
            : "{$base}/models/{$cleanMdl}:generateContent";

        $contents = [];
        foreach ($history as $turn) {
            $role    = ($turn['role'] ?? '') === 'assistant' ? 'model' : 'user';
            $content = trim(strip_tags((string) ($turn['content'] ?? '')));
            if ($content !== '') {
                $contents[] = ['role' => $role, 'parts' => [['text' => $content]]];
            }
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => strip_tags($userMessage)]]];

        $separator = str_contains($endpoint, '?') ? '&' : '?';
        $url       = $endpoint . $separator . 'key=' . urlencode($apiKey);

        $headers  = array_merge(['Accept' => 'application/json'], $customHeaders);
        $response = Http::timeout(35)->withHeaders($headers)->post($url, [
            'system_instruction' => [
                'parts' => [['text' => strip_tags($systemPrompt)]],
            ],
            'contents'         => $contents,
            'generationConfig' => [
                'temperature'     => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ]);

        $data = $response->json();
        if (!is_array($data)) {
            throw new Exception("Unexpected non-JSON response (HTTP {$response->status()}) from Gemini.");
        }
        if (isset($data['error'])) {
            throw new Exception($data['error']['message'] ?? 'Gemini request failed.');
        }

        $reply = trim((string) ($data['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if ($reply === '') {
            throw new Exception('Gemini returned an empty response.');
        }

        return ['success' => true, 'response' => $reply];
    }

    private function callAnthropic(
        string $baseUrl,
        string $apiKey,
        string $model,
        string $systemPrompt,
        array $history,
        string $userMessage,
        float $temperature,
        int $maxTokens,
        array $customHeaders
    ): array {
        $endpoint = rtrim($baseUrl, '/');
        if (!str_ends_with($endpoint, '/messages')) {
            $endpoint .= str_ends_with($endpoint, '/v1') ? '/messages' : '/v1/messages';
        }

        $turns = [];
        foreach ($history as $turn) {
            $role    = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim(strip_tags((string) ($turn['content'] ?? '')));
            if ($content !== '') {
                $turns[] = ['role' => $role, 'content' => $content];
            }
        }
        $turns[] = ['role' => 'user', 'content' => strip_tags($userMessage)];

        // Anthropic requires strict alternating user/assistant turns starting with 'user'.
        $normalized = [];
        foreach ($turns as $t) {
            if (empty($normalized)) {
                if ($t['role'] === 'assistant') {
                    continue;
                }
                $normalized[] = $t;
                continue;
            }
            $lastIdx = count($normalized) - 1;
            if ($normalized[$lastIdx]['role'] === $t['role']) {
                $normalized[$lastIdx]['content'] .= "\n" . $t['content'];
            } else {
                $normalized[] = $t;
            }
        }

        $headers = array_merge([
            'x-api-key'         => $apiKey,
            'anthropic-version' => '2023-06-01',
            'content-type'      => 'application/json',
            'accept'            => 'application/json',
        ], $customHeaders);

        $response = Http::timeout(35)->withHeaders($headers)->post($endpoint, [
            'model'       => $model,
            'system'      => strip_tags($systemPrompt),
            'messages'    => $normalized,
            'max_tokens'  => $maxTokens,
            'temperature' => max(0.0, min(1.0, $temperature)),
        ]);

        $data = $response->json();
        if (!is_array($data)) {
            throw new Exception("Unexpected non-JSON response (HTTP {$response->status()}) from Anthropic.");
        }
        if (isset($data['error'])) {
            throw new Exception($data['error']['message'] ?? 'Anthropic request failed.');
        }

        $textBlocks = array_filter((array) ($data['content'] ?? []), fn ($b) => ($b['type'] ?? '') === 'text');
        $reply      = trim(implode("\n", array_column($textBlocks, 'text')));
        if ($reply === '') {
            throw new Exception('Anthropic returned an empty response.');
        }

        return ['success' => true, 'response' => $reply];
    }

    private function normalizeOpenAiUrl(string $rawUrl): string
    {
        $url = rtrim(trim($rawUrl), '/');
        if ($url === '') {
            return 'https://api.openai.com/v1/chat/completions';
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($path === '' || $path === '/') {
            return $url . '/v1/chat/completions';
        }

        if (preg_match('#/v\d+$#i', $path)) {
            return $url . '/chat/completions';
        }

        return $url;
    }
}
