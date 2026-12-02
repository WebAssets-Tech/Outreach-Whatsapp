@extends($activeTemplate . 'layouts.master')
@section('content')
    @php
        $traits    = $bot->personality_traits ?? [];
        $toneLabel = \App\Models\AiBot::TONES[$bot->tone] ?? ucfirst($bot->tone);
        $provLabel = \App\Models\WaWeb\WaWebAiCredential::providerLabel($runtime['provider']);
    @endphp
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Simulate multi-turn customer conversations to test personality, provider API key, temperature, context memory, and handoff triggers.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.ai_bots.edit', $bot->id) }}" class="btn btn--base">
                        <i class="las la-edit"></i> @lang('Edit Bot')
                    </a>
                    <a href="{{ route('user.wa_web.ai_bots.index') }}" class="btn btn--dark">
                        <i class="las la-undo"></i> @lang('Back')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @if ($runtime['provider'] !== 'custom' && trim((string) $runtime['api_key']) === '')
                <div class="alert alert--warning mb-3">
                    <i class="las la-exclamation-triangle"></i>
                    @lang('No API key is currently set for this bot. Edit the bot or add a Saved AI API Key so the AI can generate replies.')
                </div>
            @endif

            <div class="row gy-4">
                <div class="col-lg-8">
                    <div class="card custom--card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h6 class="mb-0"><i class="las la-robot"></i> {{ __($bot->name) }}</h6>
                            <button type="button" id="clearChatMemoryBtn" class="btn btn--dark btn-sm">
                                <i class="las la-trash"></i> @lang('Clear Memory')
                            </button>
                        </div>
                        <div class="card-body">
                            <div id="playgroundMessages" class="border rounded p-3 mb-3 bg-light" style="height: 400px; overflow-y: auto;">
                                <div class="text-muted text-center my-5" id="emptyChatHint">
                                    @lang('Send a test customer message below to start chatting with') <strong>{{ __($bot->name) }}</strong>.
                                </div>
                            </div>
                            <form id="playgroundForm" class="no-submit-loader d-flex gap-2">
                                @csrf
                                <input type="text" name="playground_message" class="form--control form-two flex-grow-1 js-playground-input"
                                    placeholder="@lang('Type a simulated customer message...')" required autocomplete="off">
                                <button type="submit" id="playgroundSendBtn" class="btn btn--base btn-shadow">
                                    <i class="las la-paper-plane"></i> @lang('Send')
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card custom--card">
                        <div class="card-header">
                            <h6 class="mb-0">@lang('Persona & Provider')</h6>
                        </div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-muted">@lang('Provider')</span>
                                    <strong>{{ $provLabel }}</strong>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-muted">@lang('Model')</span>
                                    <code>{{ $runtime['model'] }}</code>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-muted">@lang('Tone')</span>
                                    <strong>{{ __($toneLabel) }}</strong>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-muted">@lang('Temperature')</span>
                                    <code>{{ number_format((float) $bot->temperature, 2) }}</code>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-muted">@lang('Context Memory')</span>
                                    <code>{{ $bot->context_memory_limit }} @lang('turns')</code>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-muted">@lang('Language')</span>
                                    <span>{{ __($traits['language'] ?? 'Auto') }}</span>
                                </li>
                                <li class="list-group-item px-0">
                                    <span class="text-muted d-block mb-1">@lang('Handoff Keywords')</span>
                                    <code>{{ $bot->handoff_keywords ?: '-' }}</code>
                                </li>
                                <li class="list-group-item px-0">
                                    <span class="text-muted d-block mb-1">@lang('Composed System Prompt')</span>
                                    <pre class="small bg-light p-2 rounded mb-0" style="max-height: 200px; overflow-y: auto; white-space: pre-wrap;">{{ $bot->buildSystemInstruction() }}</pre>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";

            let history = [];
            const memoryLimit = {{ (int) $bot->context_memory_limit }};
            const replyUrl = "{{ route('user.wa_web.ai_bots.playground.reply', $bot->id) }}";
            const csrf = "{{ csrf_token() }}";

            function appendBubble(role, text, badgeText) {
                $('#emptyChatHint').remove();
                const $box = $('#playgroundMessages');
                const safeText = $('<div>').text(text).html().replace(/\n/g, '<br>');
                const isUser = role === 'user';
                const align = isUser ? 'justify-content-end' : 'justify-content-start';
                const bg = isUser ? 'bg-primary text-white' : 'bg-white border';
                const badge = badgeText ? '<div class="mt-1"><span class="badge badge--warning">' + $('<div>').text(badgeText).html() + '</span></div>' : '';

                $box.append(
                    '<div class="d-flex ' + align + ' mb-2">' +
                    '<div class="p-2 px-3 rounded ' + bg + '" style="max-width: 80%;">' + safeText + badge + '</div>' +
                    '</div>'
                );
                $box.scrollTop($box[0].scrollHeight);
            }

            $('#clearChatMemoryBtn').on('click', function() {
                history = [];
                $('#playgroundMessages').html(
                    '<div class="text-muted text-center my-5" id="emptyChatHint">@lang("Memory cleared. Start a fresh test conversation.")</div>'
                );
            });

            const $playgroundInput = $('#playgroundForm').find('[name="playground_message"]');

            $('#playgroundForm').on('submit', function(e) {
                e.preventDefault();
                const msg = $playgroundInput.val().trim();
                if (!msg) return;

                const $btn = $('#playgroundSendBtn');
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i>');

                appendBubble('user', msg);
                $playgroundInput.val('');

                const contextSlice = memoryLimit > 0 ? history.slice(-memoryLimit) : [];

                $.ajax({
                    url: replyUrl,
                    method: 'POST',
                    contentType: 'application/json',
                    headers: { 'X-CSRF-TOKEN': csrf },
                    data: JSON.stringify({ message: msg, history: contextSlice })
                }).done(function(res) {
                    const data = res.data || {};
                    if (res.status === 'error' && !data.reply) {
                        notify('error', data.error || res.message?.[0] || "@lang('Unable to generate reply.')");
                        return;
                    }
                    const reply = data.reply || "@lang('(Handoff triggered without fallback message)')";
                    appendBubble('assistant', reply, data.handoff ? "@lang('Human Handoff Triggered')" : null);
                    history.push({ role: 'user', content: msg });
                    history.push({ role: 'assistant', content: reply });
                }).fail(function(xhr) {
                    notify('error', xhr.responseJSON?.message?.[0] || "@lang('Request failed.')");
                }).always(function() {
                    $btn.prop('disabled', false).html(orig);
                    $playgroundInput.focus();
                });
            });
        })(jQuery);
    </script>
@endpush
