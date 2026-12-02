<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\AiBot;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAiCredential;
use App\Services\WaWeb\AiBotResponder;
use App\Services\WaWeb\WaWebAiProviderClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiBotsController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web AI Persona Bots';
        $user      = getParentUser();
        $providers = WaWebAiCredential::PROVIDERS;
        $bots      = AiBot::where('user_id', $user->id)
            ->with(['waDevice', 'credential'])
            ->orderByDesc('is_default')
            ->latest('id')
            ->paginate(getPaginate());

        return view('Template::user.wa_web.ai_bots.index', compact('pageTitle', 'bots', 'providers', 'user'));
    }

    public function credentialsIndex()
    {
        $pageTitle   = 'AI Provider API Keys';
        $user        = getParentUser();
        $providers   = WaWebAiCredential::PROVIDERS;
        $credentials = WaWebAiCredential::where('user_id', $user->id)->latest('id')->get();

        return view('Template::user.wa_web.ai_bots.credentials', compact('pageTitle', 'credentials', 'providers', 'user'));
    }

    public function create()
    {
        $pageTitle   = 'Create AI Persona Bot';
        $user        = getParentUser();
        $providers   = WaWebAiCredential::PROVIDERS;
        $credentials = WaWebAiCredential::where('user_id', $user->id)->active()->latest('id')->get();
        $waDevices   = WaDevice::where('user_id', $user->id)->orderBy('title')->get();

        $bot = new AiBot([
            'tone'                 => 'friendly',
            'provider'             => $credentials->first()?->provider ?? 'openai',
            'temperature'          => 0.70,
            'max_tokens'           => 512,
            'context_memory_limit' => 8,
            'trigger_mode'         => 'all',
            'status'               => true,
        ]);

        return view('Template::user.wa_web.ai_bots.form', compact('pageTitle', 'bot', 'waDevices', 'credentials', 'providers'));
    }

    public function edit($id)
    {
        $user        = getParentUser();
        $bot         = AiBot::where('user_id', $user->id)->findOrFail($id);
        $pageTitle   = 'Edit AI Bot - ' . $bot->name;
        $providers   = WaWebAiCredential::PROVIDERS;
        $credentials = WaWebAiCredential::where('user_id', $user->id)->active()->latest('id')->get();
        $waDevices   = WaDevice::where('user_id', $user->id)->orderBy('title')->get();

        return view('Template::user.wa_web.ai_bots.form', compact('pageTitle', 'bot', 'waDevices', 'credentials', 'providers'));
    }

    public function store(Request $request, $id = 0)
    {
        $user          = getParentUser();
        $providerKeys  = array_keys(WaWebAiCredential::PROVIDERS);
        $bot           = $id ? AiBot::where('user_id', $user->id)->findOrFail($id) : new AiBot(['user_id' => $user->id]);

        $request->validate([
            'name'                 => 'required|string|max:120',
            'role'                 => 'nullable|string|max:120',
            'tone'                 => ['required', 'string', Rule::in(array_keys(AiBot::TONES))],
            'provider'             => ['required', 'string', Rule::in($providerKeys)],
            'ai_credential_id'     => 'nullable|integer',
            'model'                => 'nullable|string|max:120',
            'api_key'              => 'nullable|string|max:500',
            'base_url'             => 'nullable|url|max:500',
            'custom_headers_json'  => 'nullable|string|max:2000',
            'temperature'          => 'required|numeric|min:0|max:2',
            'max_tokens'           => 'required|integer|min:32|max:4096',
            'context_memory_limit' => 'required|integer|min:0|max:20',
            'system_prompt'        => 'required|string',
            'fallback_response'    => 'nullable|string',
            'handoff_keywords'     => 'nullable|string|max:1000',
            'wa_device_id'         => 'nullable|integer',
            'trigger_mode'         => ['required', 'string', Rule::in(['all', 'keyword', 'manual'])],
            'trigger_keywords'     => 'nullable|string|max:1000',
            'traits_language'      => 'nullable|string|max:60',
            'traits_emoji'         => 'nullable|string|max:40',
            'traits_style'         => 'nullable|string|max:60',
            'traits_guardrails'    => 'nullable|string|max:1000',
        ]);

        $credential = null;
        if ($request->filled('ai_credential_id')) {
            $credential = WaWebAiCredential::where('user_id', $user->id)->findOrFail($request->ai_credential_id);
        }

        $effectiveProvider = $credential ? $credential->provider : $request->provider;
        $providerMeta      = WaWebAiCredential::PROVIDERS[$effectiveProvider] ?? WaWebAiCredential::PROVIDERS['openai'];

        $customHeaders = $this->parseHeadersJson($request->custom_headers_json);
        $inlineApiKey  = $request->filled('api_key')
            ? trim((string) $request->api_key)
            : ($request->boolean('clear_api_key') ? null : ($bot->exists ? $bot->api_key : null));

        $waDeviceId = $request->filled('wa_device_id')
            ? WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id)->id
            : null;

        // Require at least one valid key unless Custom API allows unauthenticated endpoints (e.g. Ollama)
        if (empty($providerMeta['key_optional']) && !$credential && trim((string) $inlineApiKey) === '') {
            $fallbackSaved = WaWebAiCredential::where('user_id', $user->id)
                ->where('provider', $effectiveProvider)
                ->active()
                ->exists();
            if (!$fallbackSaved) {
                $notify[] = ['error', "Please enter an API key or select a saved credential for {$providerMeta['label']}."];
                return back()->withInput()->withNotify($notify);
            }
        }

        if ($effectiveProvider === 'custom' && !$request->filled('base_url') && !$credential?->base_url) {
            $notify[] = ['error', 'Please enter an Endpoint URL for your Custom OpenAI-Compatible API.'];
            return back()->withInput()->withNotify($notify);
        }

        $isDefault = $request->boolean('is_default');
        if ($isDefault) {
            AiBot::where('user_id', $user->id)
                ->when($bot->exists, fn ($q) => $q->where('id', '!=', $bot->id))
                ->update(['is_default' => false]);
        }

        $bot->fill([
            'name'                 => trim($request->name),
            'role'                 => $request->role ? trim($request->role) : null,
            'tone'                 => $request->tone,
            'provider'             => $effectiveProvider,
            'ai_credential_id'     => $credential?->id,
            'model'                => $request->model ? trim($request->model) : null,
            'api_key'              => $inlineApiKey,
            'base_url'             => $request->base_url ? trim((string) $request->base_url) : null,
            'custom_headers'       => $customHeaders,
            'temperature'          => round((float) $request->temperature, 2),
            'max_tokens'           => (int) $request->max_tokens,
            'context_memory_limit' => (int) $request->context_memory_limit,
            'system_prompt'        => trim($request->system_prompt),
            'personality_traits'   => [
                'language'       => trim((string) ($request->traits_language ?: 'Auto')),
                'emoji_usage'    => trim((string) ($request->traits_emoji ?: 'Minimal')),
                'response_style' => trim((string) ($request->traits_style ?: 'Clear & helpful')),
                'guardrails'     => trim((string) ($request->traits_guardrails ?? '')),
            ],
            'fallback_response'    => $request->fallback_response ? trim($request->fallback_response) : null,
            'handoff_keywords'     => $request->handoff_keywords ? trim($request->handoff_keywords) : null,
            'wa_device_id'         => $waDeviceId,
            'trigger_mode'         => $request->trigger_mode,
            'trigger_keywords'     => $request->trigger_keywords ? trim($request->trigger_keywords) : null,
            'is_default'           => $isDefault,
            'status'               => $request->boolean('status'),
        ]);
        $bot->save();

        $notify[] = ['success', $id ? 'AI Persona Bot updated successfully.' : 'AI Persona Bot created successfully.'];
        return to_route('user.wa_web.ai_bots.index')->withNotify($notify);
    }

    public function storeCredential(Request $request, $id = 0)
    {
        $user         = getParentUser();
        $providerKeys = array_keys(WaWebAiCredential::PROVIDERS);
        $credential   = $id
            ? WaWebAiCredential::where('user_id', $user->id)->findOrFail($id)
            : new WaWebAiCredential(['user_id' => $user->id]);

        $request->validate([
            'label'               => 'required|string|max:120',
            'provider'            => ['required', 'string', Rule::in($providerKeys)],
            'api_key'             => $id ? 'nullable|string|max:500' : 'nullable|string|max:500',
            'base_url'            => 'nullable|url|max:500',
            'default_model'       => 'nullable|string|max:120',
            'custom_headers_json' => 'nullable|string|max:2000',
        ]);

        $meta   = WaWebAiCredential::PROVIDERS[$request->provider];
        $apiKey = $request->filled('api_key') ? trim((string) $request->api_key) : $credential->api_key;

        if (empty($meta['key_optional']) && trim((string) $apiKey) === '') {
            $notify[] = ['error', "API key is required for {$meta['label']}."];
            return back()->withNotify($notify);
        }

        if ($request->provider === 'custom' && !$request->filled('base_url')) {
            $notify[] = ['error', 'Endpoint URL is required for Custom OpenAI-Compatible API.'];
            return back()->withNotify($notify);
        }

        $credential->fill([
            'label'          => trim($request->label),
            'provider'       => $request->provider,
            'api_key'        => $apiKey,
            'base_url'       => $request->base_url ? trim((string) $request->base_url) : null,
            'default_model'  => $request->default_model ? trim((string) $request->default_model) : $meta['default_model'],
            'custom_headers' => $this->parseHeadersJson($request->custom_headers_json),
            'status'         => $request->has('status') ? $request->boolean('status') : true,
        ]);
        $credential->save();

        $notify[] = ['success', $id ? 'AI Provider API key updated.' : 'AI Provider API key saved successfully.'];
        return back()->withNotify($notify);
    }

    public function destroyCredential($id)
    {
        $user       = getParentUser();
        $credential = WaWebAiCredential::where('user_id', $user->id)->findOrFail($id);

        AiBot::where('user_id', $user->id)
            ->where('ai_credential_id', $credential->id)
            ->update(['ai_credential_id' => null]);

        $credential->delete();

        $notify[] = ['success', 'AI Provider credential deleted.'];
        return back()->withNotify($notify);
    }

    public function testConnection(Request $request)
    {
        $user         = getParentUser();
        $providerKeys = array_keys(WaWebAiCredential::PROVIDERS);

        $request->validate([
            'ai_credential_id'    => 'nullable|integer',
            'provider'            => ['nullable', 'string', Rule::in($providerKeys)],
            'api_key'             => 'nullable|string|max:500',
            'base_url'            => 'nullable|url|max:500',
            'model'               => 'nullable|string|max:120',
            'custom_headers_json' => 'nullable|string|max:2000',
            'bot_id'              => 'nullable|integer',
        ]);

        $cred = $request->filled('ai_credential_id')
            ? WaWebAiCredential::where('user_id', $user->id)->findOrFail($request->ai_credential_id)
            : null;
        $bot = $request->filled('bot_id')
            ? AiBot::where('user_id', $user->id)->findOrFail($request->bot_id)
            : null;

        $provider = $cred?->provider ?: ($request->provider ?: ($bot?->provider ?? 'openai'));
        $meta     = WaWebAiCredential::PROVIDERS[$provider] ?? WaWebAiCredential::PROVIDERS['openai'];

        $apiKey = trim((string) ($request->api_key ?: ($cred?->api_key ?: ($bot?->api_key ?? ''))));
        if ($apiKey === '' && !$cred) {
            $fallback = WaWebAiCredential::where('user_id', $user->id)->where('provider', $provider)->active()->latest('id')->first();
            $apiKey   = trim((string) ($fallback?->api_key ?? ''));
        }

        $config = [
            'provider'       => $provider,
            'api_key'        => $apiKey,
            'model'          => trim((string) ($request->model ?: ($cred?->default_model ?: ($bot?->model ?? $meta['default_model'])))),
            'base_url'       => trim((string) ($request->base_url ?: ($cred?->base_url ?: ($bot?->base_url ?? $meta['default_url'])))),
            'custom_headers' => $this->parseHeadersJson($request->custom_headers_json) ?: ($cred?->custom_headers ?? ($bot?->custom_headers ?? [])),
        ];

        $result = (new WaWebAiProviderClient())->testConnection($config);

        if ($result['success']) {
            return apiResponse('ai_test_ok', 'success', [$result['message']], ['reply' => $result['reply']]);
        }

        return apiResponse('ai_test_failed', 'error', [$result['message']]);
    }

    public function toggleStatus($id)
    {
        $user        = getParentUser();
        $bot         = AiBot::where('user_id', $user->id)->findOrFail($id);
        $bot->status = !$bot->status;
        $bot->save();

        $notify[] = ['success', 'AI Bot status updated.'];
        return back()->withNotify($notify);
    }

    public function duplicate($id)
    {
        $user             = getParentUser();
        $source           = AiBot::where('user_id', $user->id)->findOrFail($id);
        $copy             = $source->replicate(['total_replies', 'is_default']);
        $copy->name       = $source->name . ' (Copy)';
        $copy->is_default = false;
        $copy->total_replies = 0;
        $copy->save();

        $notify[] = ['success', 'AI Persona Bot duplicated successfully.'];
        return to_route('user.wa_web.ai_bots.edit', $copy->id)->withNotify($notify);
    }

    public function playground($id)
    {
        $user      = getParentUser();
        $bot       = AiBot::where('user_id', $user->id)->with('credential')->findOrFail($id);
        $pageTitle = 'Playground - ' . $bot->name;
        $runtime   = $bot->resolveRuntimeConfig();

        return view('Template::user.wa_web.ai_bots.playground', compact('pageTitle', 'bot', 'runtime'));
    }

    public function playgroundReply(Request $request, $id)
    {
        $user = getParentUser();
        $bot  = AiBot::where('user_id', $user->id)->findOrFail($id);

        $request->validate([
            'message'           => 'required|string|max:2000',
            'history'           => 'nullable|array|max:40',
            'history.*.role'    => 'required|string|in:user,assistant',
            'history.*.content' => 'required|string|max:4000',
        ]);

        $history = array_values(array_map(fn ($item) => [
            'role'    => $item['role'],
            'content' => (string) $item['content'],
        ], $request->input('history', [])));

        $result = (new AiBotResponder())->replyWithBot($bot, (string) $request->message, $history);

        if (!$result['success'] && empty($result['response'])) {
            return apiResponse('ai_error', 'error', [$result['error'] ?? 'AI provider error.'], [
                'reply'   => null,
                'handoff' => false,
                'error'   => $result['error'] ?? 'AI provider error.',
            ]);
        }

        return apiResponse('ai_reply', 'success', ['Reply generated.'], [
            'reply'   => $result['response'],
            'handoff' => (bool) ($result['handoff'] ?? false),
            'error'   => $result['error'] ?? null,
        ]);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        $bot  = AiBot::where('user_id', $user->id)->findOrFail($id);
        $bot->delete();

        $notify[] = ['success', 'AI Persona Bot deleted successfully.'];
        return back()->withNotify($notify);
    }

    /**
     * @return array<string, string>
     */
    private function parseHeadersJson(?string $raw): array
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded)) {
            return [];
        }

        $clean = [];
        foreach ($decoded as $k => $v) {
            if (is_string($k) && trim($k) !== '' && (is_scalar($v) || $v === null)) {
                $clean[trim($k)] = (string) $v;
            }
        }

        return $clean;
    }
}
