@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Create REST API keys for external integrations using POST') <code>{{ url('api/wa-web/v1/send-message') }}</code></p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#newAppModal">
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
                                <td>{{ __($app->name) }}</td>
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
                                        <a href="{{ route('user.wa_web.apps.logs', $app->id) }}" class="btn btn--info btn-sm">@lang('Logs')</a>
                                        <form action="{{ route('user.wa_web.apps.toggle', $app->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $app->status ? __('Disable') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.apps.destroy', $app->id) }}" method="POST" class="d-inline">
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

    <div class="modal custom--modal fade" id="newAppModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Create WhatsApp Web App')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.apps.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('App Name')</label><input type="text" name="name" class="form--control form-two" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Connected Device')</label>
                            <select name="wa_device_id" class="form--control form-two" required>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option> @endforeach
                            </select>
                        </div>
                        <div class="form-group"><label class="label-two">@lang('Webhook URL (Optional)')</label><input type="url" name="webhook_url" class="form--control form-two"></div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Generate Keys')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
