@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Create REST API keys for external integrations using POST') <code>{{ url('api/wa-web/v1/send-message') }}</code></p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" id="openNewAppBtn">
                    <i class="las la-plus"></i> @lang('Create App')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Name')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('App Key')</th>
                            <th>@lang('Auth Key')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($apps as $app)
                            <tr>
                                <td>
                                    <a href="{{ route('user.wa_web.apps.show', $app->id) }}" class="fw-semibold text-decoration-none">
                                        {{ __($app->name) }}
                                    </a>
                                    @if ($app->webhook_url)
                                        <div class="fs-11 text-muted text-truncate" style="max-width:220px;">{{ $app->webhook_url }}</div>
                                    @endif
                                </td>
                                <td>{{ __($app->device->title ?? '-') }}</td>
                                <td><code>{{ $app->app_key }}</code></td>
                                <td><code>{{ $app->auth_key }}</code></td>
                                <td>
                                    @if ($app->status)
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Disabled')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.apps.show', $app->id) }}" class="btn btn--outline-base btn-sm">@lang('API Guide')</a>
                                        <a href="{{ route('user.wa_web.apps.logs', $app->id) }}" class="btn btn--info btn-sm">@lang('Logs') ({{ $app->logs_count }})</a>
                                        <button type="button" class="btn btn--base btn-sm editAppBtn"
                                            data-action="{{ route('user.wa_web.apps.update', $app->id) }}"
                                            data-name="{{ $app->name }}"
                                            data-device-id="{{ $app->wa_device_id }}"
                                            data-webhook="{{ $app->webhook_url }}">
                                            <i class="las la-edit"></i>
                                        </button>
                                        <form action="{{ route('user.wa_web.apps.toggle', $app->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $app->status ? __('Disable') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.apps.destroy', $app->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this app integration?')');">
                                            @csrf @method('DELETE') <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="appFormModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="appModalTitle">@lang('Create WhatsApp Web App')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form id="appModalForm" action="{{ route('user.wa_web.apps.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('App Name')*</label><input type="text" name="name" id="appNameInput" class="form--control form-two" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Connected Device')*</label>
                            <select name="wa_device_id" id="appDeviceSelect" class="form--control form-two" required>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option> @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-0"><label class="label-two">@lang('Webhook URL (Optional)')</label><input type="url" name="webhook_url" id="appWebhookInput" class="form--control form-two"></div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100" id="appModalSubmitBtn">@lang('Generate Keys')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const storeUrl = @json(route('user.wa_web.apps.store'));
            const modalEl = document.getElementById('appFormModal');
            const $appForm = $('#appModalForm');

            $('#openNewAppBtn').on('click', function() {
                $('#appModalTitle').text('Create WhatsApp Web App');
                $appForm.attr('action', storeUrl);
                $appForm.find('[name="name"]').val('');
                $appForm.find('[name="webhook_url"]').val('');
                $('#appModalSubmitBtn').text('Generate Keys');
                new bootstrap.Modal(modalEl).show();
            });

            $('.editAppBtn').on('click', function() {
                const btn = $(this);
                $('#appModalTitle').text('Edit WhatsApp Web App');
                $appForm.attr('action', btn.data('action'));
                $appForm.find('[name="name"]').val(btn.data('name'));
                $appForm.find('[name="wa_device_id"]').val(btn.data('device-id'));
                $appForm.find('[name="webhook_url"]').val(btn.data('webhook') || '');
                $('#appModalSubmitBtn').text('Update App');
                new bootstrap.Modal(modalEl).show();
            });
        })(jQuery);
    </script>
@endpush
