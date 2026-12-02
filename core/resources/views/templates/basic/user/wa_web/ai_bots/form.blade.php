@extends($activeTemplate . 'layouts.master')
@section('content')
    @php
        $traits            = $bot->personality_traits ?? [];
        $activeTriggerMode = old('trigger_mode', $bot->trigger_mode ?: 'all');
        $activeProvider    = old('provider', $bot->provider ?: 'openai');
        if ($activeProvider === 'default') {
            $activeProvider = 'openai';
        }
        $headersJsonDefault = $bot->custom_headers ? json_encode($bot->custom_headers, JSON_PRETTY_PRINT) : '';
    @endphp

    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Configure your own AI provider API key, personality traits, temperature, context memory, and WhatsApp Web device routing.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    @if ($bot->exists)
                        <a href="{{ route('user.wa_web.ai_bots.playground', $bot->id) }}" class="btn btn--info btn-shadow">
                            <i class="las la-comments"></i> @lang('Open Playground')
                        </a>
                    @endif
                    <a href="{{ route('user.wa_web.ai_bots.index') }}" class="btn btn--dark">
                        <i class="las la-undo"></i> @lang('Back')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="card custom--card mb-4">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span class="fw-semibold"><i class="las la-magic text--base"></i> @lang('Quick Persona Presets:')</span>
                    <div class="btn--group">
                        <button type="button" class="btn btn--outline-base btn-sm presetBotBtn"
                            data-role="Sales & Conversion Specialist"
                            data-tone="persuasive"
                            data-temp="0.65"
                            data-memory="10"
                            data-style="Persuasive, benefit-focused, always ends with a clear call to action"
                            data-prompt="You represent our sales team. Answer product questions clearly, highlight key benefits, address pricing objections politely, and guide the customer toward booking a demo or placing an order.">
                            @lang('Sales Closer')
                        </button>
                        <button type="button" class="btn btn--outline-base btn-sm presetBotBtn"
                            data-role="24/7 Customer Support Agent"
                            data-tone="empathetic"
                            data-temp="0.35"
                            data-memory="12"
                            data-style="Step-by-step, reassuring, accurate"
                            data-prompt="You are a patient customer support specialist. Troubleshoot issues clearly step by step, verify order or account details when needed, and escalate to a human agent if the issue requires manual intervention.">
                            @lang('Support Specialist')
                        </button>
                        <button type="button" class="btn btn--outline-base btn-sm presetBotBtn"
                            data-role="Appointment & Lead Qualifier"
                            data-tone="friendly"
                            data-temp="0.50"
                            data-memory="8"
                            data-style="Short conversational questions, one step at a time"
                            data-prompt="Your goal is to qualify incoming leads and book appointments. Ask for their name, service needed, preferred date/time, and confirm the booking clearly.">
                            @lang('Appointment Setter')
                        </button>
                    </div>
                </div>
            </div>

            <div class="information-wrapper">
                <form action="{{ route('user.wa_web.ai_bots.store', $bot->id ?? 0) }}" method="POST" class="information-main-form">
                    @csrf
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Bot Name')*</label>
                                <input type="text" name="name" id="botNameInput" class="form--control form-two"
                                    value="{{ old('name', $bot->name) }}" placeholder="@lang('e.g. Sales Support Bot')" required>
                                <small class="text-muted">@lang('Internal label only — your public company or persona name goes in System Prompt below.')</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Bot Role / Title')</label>
                                <input type="text" name="role" id="botRoleInput" class="form--control form-two"
                                    value="{{ old('role', $bot->role) }}" placeholder="@lang('e.g. E-commerce Sales Specialist')">
                            </div>
                        </div>

                        {{-- Provider & User API Credentials --}}
                        <div class="col-12">
                            <div class="card border rounded p-3 bg-light">
                                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                                    <h6 class="mb-0"><i class="las la-plug text--base"></i> @lang('AI Engine & API Key Configuration')</h6>
                                    <button type="button" class="btn btn--info btn-sm" id="testBotConnectionBtn">
                                        <i class="las la-vial"></i> @lang('Test API Connection')
                                    </button>
                                </div>
                                <div class="row gy-3">
                                    <div class="col-md-4">
                                        <div class="form-group mb-0">
                                            <label class="label-two d-flex justify-content-between align-items-center">
                                                <span>@lang('Saved API Key (Optional)')</span>
                                                <a href="{{ route('user.wa_web.ai_bots.credentials.index') }}" class="text--base fs-12 fw-semibold">
                                                    @lang('Manage Keys')
                                                </a>
                                            </label>
                                            <select name="ai_credential_id" id="botCredentialSelect" class="form--control form-two">
                                                <option value="">@lang('Use Inline Settings Below')</option>
                                                @foreach ($credentials as $cred)
                                                    <option value="{{ $cred->id }}"
                                                        data-label="{{ $cred->label }}"
                                                        data-provider="{{ $cred->provider }}"
                                                        data-model="{{ $cred->default_model }}"
                                                        data-base-url="{{ $cred->base_url }}"
                                                        data-masked-key="{{ $cred->maskedKey() }}"
                                                        data-headers="{{ $cred->custom_headers ? json_encode($cred->custom_headers) : '' }}"
                                                        @selected((int) old('ai_credential_id', $bot->ai_credential_id) === (int) $cred->id)>
                                                        {{ __($cred->label) }} ({{ $providers[$cred->provider]['label'] ?? strtoupper($cred->provider) }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('AI Provider')*</label>
                                            <select name="provider" id="botProviderSelect" class="form--control form-two" required>
                                                @foreach ($providers as $key => $meta)
                                                    <option value="{{ $key }}"
                                                        data-default-model="{{ $meta['default_model'] }}"
                                                        data-model-hint="{{ $meta['model_hint'] }}"
                                                        data-requires-url="{{ $meta['requires_url'] ? 1 : 0 }}"
                                                        @selected($activeProvider === $key)>
                                                        {{ $meta['label'] }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Model Name')</label>
                                            <input type="text" name="model" id="botModelInput" class="form--control form-two"
                                                value="{{ old('model', $bot->model) }}" placeholder="e.g. llama-3.3-70b-versatile">
                                            <small class="text-muted" id="providerModelHint"></small>
                                        </div>
                                    </div>

                                    <div class="col-12 d-none" id="savedCredSummaryBanner">
                                        <div class="alert alert--success mb-0 d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3">
                                            <div>
                                                <i class="las la-check-circle"></i>
                                                <span id="savedCredSummaryText"></span>
                                            </div>
                                            <button type="button" class="btn btn--outline-base btn-sm" id="toggleInlineOverridesBtn">
                                                @lang('Show Optional Overrides')
                                            </button>
                                        </div>
                                    </div>

                                    <div class="col-12" id="inlineApiFieldsWrap">
                                        <div class="row gy-3">
                                            <div class="col-md-6">
                                                <div class="form-group mb-0">
                                                    <label class="label-two">@lang('Inline API Key')</label>
                                                    <input type="text" name="api_key" id="botApiKeyInput" class="form--control form-two"
                                                        value="{{ old('api_key') }}"
                                                        placeholder="{{ $bot->api_key ? __('Saved key present (leave blank to keep, or enter new key)') : __('Paste your Groq / OpenRouter / Gemini / OpenAI / Anthropic key') }}">
                                                </div>
                                            </div>
                                            <div class="col-md-6" id="botBaseUrlWrap">
                                                <div class="form-group mb-0">
                                                    <label class="label-two">@lang('Endpoint / Base URL') <span class="text-muted" id="baseUrlOptionalTag">(@lang('Optional / Required for Custom'))</span></label>
                                                    <input type="url" name="base_url" id="botBaseUrlInput" class="form--control form-two"
                                                        value="{{ old('base_url', $bot->base_url) }}"
                                                        placeholder="https://api.example.com/v1/chat/completions">
                                                </div>
                                            </div>

                                            <div class="col-12">
                                                <div class="form-group mb-0">
                                                    <label class="label-two">@lang('Custom Request Headers JSON (Optional)')</label>
                                                    <input type="text" name="custom_headers_json" id="botHeadersInput" class="form--control form-two"
                                                        value="{{ old('custom_headers_json', $headersJsonDefault) }}"
                                                        placeholder='{"X-Custom-Header": "value"}'>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Personality Tone')*</label>
                                <select name="tone" id="botToneSelect" class="form--control form-two" required>
                                    @foreach (\App\Models\AiBot::TONES as $key => $label)
                                        <option value="{{ $key }}" @selected(old('tone', $bot->tone ?: 'friendly') === $key)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Reply Language')</label>
                                <input type="text" name="traits_language" class="form--control form-two"
                                    value="{{ old('traits_language', $traits['language'] ?? 'Auto') }}" placeholder="Auto (match customer)">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Emoji Usage')</label>
                                <select name="traits_emoji" class="form--control form-two">
                                    @foreach (['None', 'Minimal', 'Moderate', 'Expressive'] as $em)
                                        <option value="{{ $em }}" @selected(old('traits_emoji', $traits['emoji_usage'] ?? 'Minimal') === $em)>{{ __($em) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Response Style')</label>
                                <input type="text" name="traits_style" id="botStyleInput" class="form--control form-two"
                                    value="{{ old('traits_style', $traits['response_style'] ?? 'Clear & helpful') }}"
                                    placeholder="@lang('e.g. Concise bullet points, max 3 sentences')">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Behavioral Guardrails (Optional)')</label>
                                <input type="text" name="traits_guardrails" class="form--control form-two"
                                    value="{{ old('traits_guardrails', $traits['guardrails'] ?? '') }}"
                                    placeholder="@lang('e.g. Never invent prices or promise unauthorized refunds.')">
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('System Prompt & Business Instructions')*</label>
                                <textarea name="system_prompt" id="botSystemPrompt" rows="6" class="form--control form-two" required
                                    placeholder="@lang('Describe your products, pricing, hours, policies, and how this persona should handle inquiries...')">{!! old('system_prompt', $bot->system_prompt) !!}</textarea>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Max Output Tokens')*</label>
                                <input type="number" name="max_tokens" class="form--control form-two" min="32" max="4096"
                                    value="{{ old('max_tokens', $bot->max_tokens ?? 512) }}" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two d-flex justify-content-between">
                                    <span>@lang('Temperature')</span>
                                    <strong id="tempValueBadge">{{ number_format((float) old('temperature', $bot->temperature ?? 0.7), 2) }}</strong>
                                </label>
                                <input type="range" name="temperature" id="botTempRange" class="form-range" min="0" max="2" step="0.05"
                                    value="{{ old('temperature', $bot->temperature ?? 0.7) }}">
                                <small class="text-muted">@lang('0.0 = deterministic, 0.7 = balanced, 1.5+ = creative')</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Context Memory (Previous Messages)')*</label>
                                <input type="number" name="context_memory_limit" id="botMemoryInput" class="form--control form-two" min="0" max="20"
                                    value="{{ old('context_memory_limit', $bot->context_memory_limit ?? 8) }}" required>
                                <small class="text-muted">@lang('Recent turns (0–20) passed to AI for memory.')</small>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Assign WA Web QR Device (Optional)')</label>
                                <select name="wa_device_id" class="form--control form-two">
                                    <option value="">@lang('All WA Web Devices (when Default)')</option>
                                    @foreach ($waDevices as $dev)
                                        <option value="{{ $dev->id }}" @selected((int) old('wa_device_id', $bot->wa_device_id) === (int) $dev->id)>
                                            {{ __($dev->title) }}{{ $dev->phone_number ? ' (' . $dev->phone_number . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Trigger Mode')*</label>
                                <select name="trigger_mode" id="triggerModeSelect" class="form--control form-two" required>
                                    <option value="all" @selected($activeTriggerMode === 'all')>@lang('All Incoming Messages')</option>
                                    <option value="keyword" @selected($activeTriggerMode === 'keyword')>@lang('Keyword Activated')</option>
                                    <option value="manual" @selected($activeTriggerMode === 'manual')>@lang('Manual / Playground Only')</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-12 {{ $activeTriggerMode === 'keyword' ? '' : 'd-none' }}" id="triggerKeywordsWrap">
                            <div class="form-group">
                                <label class="label-two">@lang('Activation Keywords (comma or newline separated)')</label>
                                <input type="text" name="trigger_keywords" class="form--control form-two"
                                    value="{{ old('trigger_keywords', $bot->trigger_keywords) }}"
                                    placeholder="price, quote, buy, order">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Human Handoff Keywords (comma separated)')</label>
                                <input type="text" name="handoff_keywords" class="form--control form-two"
                                    value="{{ old('handoff_keywords', $bot->handoff_keywords) }}"
                                    placeholder="agent, human, manager, talk to support">
                                <small class="text-muted">@lang('Matching any keyword sends fallback response and pauses AI on that WA Web chat.')</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Fallback / Handoff Response')</label>
                                <input type="text" name="fallback_response" class="form--control form-two"
                                    value="{{ old('fallback_response', $bot->fallback_response) }}"
                                    placeholder="@lang('Connecting you with a human team member now.')">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label fw-semibold mb-1">@lang('Set as Default Fallback Bot')</label>
                                <div class="form--switch">
                                    <input class="form-check-input" type="checkbox" role="switch" name="is_default" value="1"
                                        @checked(old('is_default', $bot->is_default)) />
                                </div>
                                <small class="text-muted">@lang('Used when no device-specific bot matches an incoming WA Web chat.')</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label fw-semibold mb-1">@lang('Active Status')</label>
                                <div class="form--switch">
                                    <input class="form-check-input" type="checkbox" role="switch" name="status" value="1"
                                        @checked(old('status', $bot->status ?? true)) />
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn--base btn-shadow">
                                <i class="las la-save"></i> {{ $bot->exists ? __('Update AI Persona Bot') : __('Create AI Persona Bot') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";

            const $botForm = $('form.information-main-form');
            const $botName = $botForm.find('[name="name"]');
            const $botRole = $botForm.find('[name="role"]');
            const $botTone = $botForm.find('[name="tone"]');
            const $botTemp = $botForm.find('[name="temperature"]');
            const $botMemory = $botForm.find('[name="context_memory_limit"]');
            const $botStyle = $botForm.find('[name="traits_style"]');
            const $botPrompt = $botForm.find('[name="system_prompt"]');
            const $botTrigger = $botForm.find('[name="trigger_mode"]');
            const $botCred = $botForm.find('[name="ai_credential_id"]');
            const $botProvider = $botForm.find('[name="provider"]');
            const $botModel = $botForm.find('[name="model"]');
            const $botApiKey = $botForm.find('[name="api_key"]');
            const $botBaseUrl = $botForm.find('[name="base_url"]');
            const $botHeaders = $botForm.find('[name="custom_headers_json"]');

            $botTemp.on('input change', function() {
                $('#tempValueBadge').text(parseFloat($(this).val()).toFixed(2));
            });

            $botTrigger.on('change', function() {
                $('#triggerKeywordsWrap').toggleClass('d-none', $(this).val() !== 'keyword');
            });

            function syncProviderMeta() {
                const $opt = $botProvider.find('option:selected');
                const hint = $opt.data('model-hint') || '';
                const defModel = $opt.data('default-model') || '';
                const reqUrl = Number($opt.data('requires-url')) === 1;

                $('#providerModelHint').text(hint ? '@lang("Examples:") ' + hint : '');
                if (!$botModel.val()) {
                    $botModel.attr('placeholder', defModel);
                }
                $('#baseUrlOptionalTag').text(reqUrl ? '(@lang("Required for Custom API"))' : '(@lang("Optional override"))');
            }

            $botProvider.on('change', syncProviderMeta);
            syncProviderMeta();

            function applyCredentialSelection(populateValues) {
                const $opt = $botCred.find('option:selected');
                const hasSaved = Boolean($botCred.val());

                if (hasSaved) {
                    const prov = $opt.attr('data-provider') || '';
                    const savedModel = $opt.attr('data-model') || '';
                    const savedBaseUrl = $opt.attr('data-base-url') || '';
                    const savedHeaders = $opt.attr('data-headers') || '';
                    const label = $opt.attr('data-label') || $opt.text().trim();
                    const maskedKey = $opt.attr('data-masked-key') || '';

                    if (prov) {
                        $botProvider.val(prov);
                        syncProviderMeta();
                    }

                    if (populateValues) {
                        $botModel.val(savedModel);
                        $botApiKey.val('');
                        $botBaseUrl.val('');
                        $botHeaders.val('');
                    } else if (!$botModel.val() && savedModel) {
                        $botModel.attr('placeholder', savedModel);
                    }

                    const keyInfo = maskedKey ? ' (' + maskedKey + ')' : '';
                    const urlInfo = savedBaseUrl ? ' &bull; Endpoint: <code>' + $('<div>').text(savedBaseUrl).html() + '</code>' : '';
                    $('#savedCredSummaryText').html(
                        '@lang("Using Saved Key:") <strong>' + $('<div>').text(label + keyInfo).html() + '</strong>' + urlInfo + ' — @lang("API key, endpoint, and headers are inherited automatically.")'
                    );
                    $('#savedCredSummaryBanner').removeClass('d-none');

                    const hasInlineOverride = Boolean($botApiKey.val() || $botBaseUrl.val() || $botHeaders.val());
                    $('#inlineApiFieldsWrap').toggleClass('d-none', !hasInlineOverride);
                    $('#toggleInlineOverridesBtn').text(hasInlineOverride ? "@lang('Hide Overrides')" : "@lang('Show Optional Overrides')");
                } else {
                    $('#savedCredSummaryBanner').addClass('d-none');
                    $('#inlineApiFieldsWrap').removeClass('d-none');
                }
            }

            $botCred.on('change', function() {
                applyCredentialSelection(true);
            });

            $('#toggleInlineOverridesBtn').on('click', function() {
                const $wrap = $('#inlineApiFieldsWrap');
                const hidden = $wrap.hasClass('d-none');
                $wrap.toggleClass('d-none', !hidden);
                $(this).text(hidden ? "@lang('Hide Overrides')" : "@lang('Show Optional Overrides')");
            });

            applyCredentialSelection(false);

            $('.presetBotBtn').on('click', function() {
                const $btn = $(this);
                if (!$botName.val().trim()) {
                    $botName.val($btn.text().trim() + ' Bot');
                }
                $botRole.val($btn.data('role'));
                $botTone.val($btn.data('tone'));
                $botTemp.val($btn.data('temp')).trigger('change');
                $botMemory.val($btn.data('memory'));
                $botStyle.val($btn.data('style'));
                $botPrompt.val($btn.data('prompt'));
            });

            $('#testBotConnectionBtn').on('click', function() {
                const $btn = $(this);
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + '@lang("Testing...")');

                $.post("{{ route('user.wa_web.ai_bots.credentials.test') }}", {
                    _token: "{{ csrf_token() }}",
                    bot_id: {{ (int) ($bot->id ?? 0) }},
                    ai_credential_id: $botCred.val(),
                    provider: $botProvider.val(),
                    model: $botModel.val(),
                    api_key: $botApiKey.val(),
                    base_url: $botBaseUrl.val(),
                    custom_headers_json: $botHeaders.val()
                }).done(function(res) {
                    if (res.status === 'success') {
                        notify('success', (res.message?.[0] || 'Connected!') + (res.data?.reply ? ' (' + res.data.reply + ')' : ''));
                    } else {
                        notify('error', res.message?.[0] || 'Connection failed');
                    }
                }).fail(function(xhr) {
                    notify('error', xhr.responseJSON?.message?.[0] || 'Connection test failed');
                }).always(function() {
                    $btn.prop('disabled', false).html(orig);
                });
            });
        })(jQuery);
    </script>
@endpush
