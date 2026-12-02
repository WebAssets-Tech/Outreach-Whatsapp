@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Manage your own API keys for Groq, OpenRouter, Google Gemini, OpenAI, Anthropic, or Custom API endpoints.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.ai_bots.index') }}" class="btn btn--dark">
                        <i class="las la-robot"></i> @lang('AI Persona Bots')
                    </a>
                    <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#addCredentialModal">
                        <i class="las la-plus"></i> @lang('Add AI API Key')
                    </button>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="card custom--card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h6 class="mb-0"><i class="las la-key text--base"></i> @lang('Your Saved AI Provider API Keys')</h6>
                        <small class="text-muted">@lang('Add keys once and select them in any WhatsApp Web AI Persona Bot.')</small>
                    </div>
                    <button type="button" class="btn btn--outline-base btn-sm" data-bs-toggle="modal" data-bs-target="#addCredentialModal">
                        <i class="las la-plus"></i> @lang('New API Key')
                    </button>
                </div>
                <div class="card-body">
                    @if ($credentials->isEmpty())
                        <div class="text-center py-4">
                            <p class="text-muted mb-3">
                                @lang('No saved AI provider API keys yet. Click "Add AI API Key" to connect Groq, OpenRouter, Google Gemini, OpenAI, Anthropic, or a Custom API.')
                            </p>
                            <button type="button" class="btn btn--base btn-sm" data-bs-toggle="modal" data-bs-target="#addCredentialModal">
                                <i class="las la-key"></i> @lang('Add Your First API Key')
                            </button>
                        </div>
                    @else
                        <div class="dashboard-table">
                            <table class="table table--responsive--lg mb-0">
                                <thead>
                                    <tr>
                                        <th>@lang('Label')</th>
                                        <th>@lang('Provider')</th>
                                        <th>@lang('Default Model')</th>
                                        <th>@lang('API Key')</th>
                                        <th>@lang('Endpoint')</th>
                                        <th>@lang('Action')</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($credentials as $cred)
                                        <tr>
                                            <td><strong>{{ __($cred->label) }}</strong></td>
                                            <td><span class="badge badge--primary">{{ $providers[$cred->provider]['label'] ?? strtoupper($cred->provider) }}</span></td>
                                            <td><code>{{ $cred->default_model ?: '-' }}</code></td>
                                            <td><code>{{ $cred->maskedKey() }}</code></td>
                                            <td class="fs-12 text-muted">{{ $cred->base_url ? \Illuminate\Support\Str::limit($cred->base_url, 38) : __('Default') }}</td>
                                            <td>
                                                <div class="btn--group">
                                                    <button type="button" class="btn btn--info btn-sm testSavedCredBtn"
                                                        data-id="{{ $cred->id }}">
                                                        <i class="las la-vial"></i> @lang('Test')
                                                    </button>
                                                    <button type="button" class="btn btn--base btn-sm editSavedCredBtn"
                                                        data-id="{{ $cred->id }}"
                                                        data-action="{{ route('user.wa_web.ai_bots.credentials.store', $cred->id) }}"
                                                        data-label="{{ $cred->label }}"
                                                        data-provider="{{ $cred->provider }}"
                                                        data-model="{{ $cred->default_model }}"
                                                        data-base-url="{{ $cred->base_url }}">
                                                        <i class="las la-edit"></i> @lang('Edit')
                                                    </button>
                                                    <form action="{{ route('user.wa_web.ai_bots.credentials.destroy', $cred->id) }}" method="POST"
                                                        class="d-inline no-submit-loader" onsubmit="return confirm('@lang('Delete this saved AI credential?')')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: Add / Edit User AI Provider API Key --}}
    <div class="modal custom--modal fade" id="addCredentialModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('Add AI Provider API Key')</h5>
                        <p class="modal-subtitle">@lang('Connect Groq, OpenRouter, Google Gemini, OpenAI, Anthropic, or a Custom API endpoint.')</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('user.wa_web.ai_bots.credentials.store') }}" method="POST" id="credentialModalForm"
                        data-store-url="{{ route('user.wa_web.ai_bots.credentials.store') }}" data-editing-id="">
                        @csrf
                        <div class="form-group">
                            <label class="label-two">@lang('Connection Label')*</label>
                            <input type="text" name="label" class="form--control form-two" placeholder="@lang('e.g. My Groq Key')" required>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('AI Provider')*</label>
                            <select name="provider" id="credProviderSelect" class="form--control form-two" required>
                                @foreach ($providers as $key => $meta)
                                    <option value="{{ $key }}" data-default-model="{{ $meta['default_model'] }}" data-requires-url="{{ $meta['requires_url'] ? 1 : 0 }}">
                                        {{ $meta['label'] }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('API Key')</label>
                            <input type="text" name="api_key" id="credApiKeyInput" class="form--control form-two" placeholder="@lang('Paste your provider API key (e.g. sk-or-v1-... for OpenRouter)')">
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Default Model')</label>
                            <input type="text" name="default_model" id="credModelInput" class="form--control form-two" value="gpt-4o-mini">
                        </div>
                        <div class="form-group" id="credBaseUrlGroup">
                            <label class="label-two">@lang('Custom Endpoint URL (Optional unless Custom Provider)')</label>
                            <input type="url" name="base_url" id="credBaseUrlInput" class="form--control form-two" placeholder="https://api.example.com/v1/chat/completions">
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn--info" id="testModalCredBtn">
                                <i class="las la-vial"></i> @lang('Test Key')
                            </button>
                            <button type="submit" class="btn btn--base flex-grow-1">
                                <i class="las la-save"></i> @lang('Save API Key')
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";

            const $credForm = $('#credentialModalForm');
            const $credProvider = $credForm.find('[name="provider"]');
            const $credLabel = $credForm.find('[name="label"]');
            const $credApiKey = $credForm.find('[name="api_key"]');
            const $credModel = $credForm.find('[name="default_model"]');
            const $credBaseUrl = $credForm.find('[name="base_url"]');
            let suppressCredAutoModel = false;

            $credProvider.on('change', function() {
                const $opt = $(this).find('option:selected');
                if (!suppressCredAutoModel) {
                    $credModel.val($opt.data('default-model') || '');
                }
                const reqUrl = Number($opt.data('requires-url')) === 1;
                $credBaseUrl.prop('required', reqUrl);
            }).trigger('change');

            $(document).on('click', '[data-bs-target="#addCredentialModal"]', function() {
                $credForm.attr('action', $credForm.data('store-url')).data('editing-id', '');
                $('#addCredentialModal .modal-title').text("@lang('Add AI Provider API Key')");
                $credLabel.val('');
                $credApiKey.val('').attr('placeholder', "@lang('Paste your provider API key (e.g. sk-or-v1-... for OpenRouter)')");
                $credBaseUrl.val('');
                suppressCredAutoModel = false;
                $credProvider.trigger('change');
            });

            $(document).on('click', '.editSavedCredBtn', function() {
                const $btn = $(this);
                $credForm.attr('action', $btn.attr('data-action')).data('editing-id', $btn.attr('data-id') || '');
                $('#addCredentialModal .modal-title').text("@lang('Edit AI Provider API Key')");
                $credLabel.val($btn.attr('data-label') || '');
                suppressCredAutoModel = true;
                $credProvider.val($btn.attr('data-provider') || 'openai').trigger('change');
                suppressCredAutoModel = false;
                $credModel.val($btn.attr('data-model') || '');
                $credBaseUrl.val($btn.attr('data-base-url') || '');
                $credApiKey.val('').attr('placeholder', "@lang('Leave blank to keep existing key, or paste full new key')");
                $('#addCredentialModal').modal('show');
            });

            $('.testSavedCredBtn').on('click', function() {
                const $btn = $(this);
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i>');

                $.post("{{ route('user.wa_web.ai_bots.credentials.test') }}", {
                    _token: "{{ csrf_token() }}",
                    ai_credential_id: $btn.attr('data-id')
                }).done(function(res) {
                    if (res.status === 'success') {
                        notify('success', (res.message?.[0] || 'Verified!') + (res.data?.reply ? ' (' + res.data.reply + ')' : ''));
                    } else {
                        notify('error', res.message?.[0] || 'Connection failed');
                    }
                }).fail(function(xhr) {
                    notify('error', xhr.responseJSON?.message?.[0] || 'Test request failed');
                }).always(function() {
                    $btn.prop('disabled', false).html(orig);
                });
            });

            $('#testModalCredBtn').on('click', function() {
                const $btn = $(this);
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i>');

                $.post("{{ route('user.wa_web.ai_bots.credentials.test') }}", {
                    _token: "{{ csrf_token() }}",
                    ai_credential_id: $credForm.data('editing-id') || '',
                    provider: $credProvider.val(),
                    api_key: $credApiKey.val(),
                    model: $credModel.val(),
                    base_url: $credBaseUrl.val()
                }).done(function(res) {
                    if (res.status === 'success') {
                        notify('success', (res.message?.[0] || 'Verified!') + (res.data?.reply ? ' (' + res.data.reply + ')' : ''));
                    } else {
                        notify('error', res.message?.[0] || 'Connection failed');
                    }
                }).fail(function(xhr) {
                    notify('error', xhr.responseJSON?.message?.[0] || 'Test request failed');
                }).always(function() {
                    $btn.prop('disabled', false).html(orig);
                });
            });
        })(jQuery);
    </script>
@endpush
