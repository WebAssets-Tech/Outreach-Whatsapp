@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Manage your standalone QR-linked WhatsApp numbers, campaigns, and automation.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.devices.index') }}" class="btn btn--info btn-shadow">
                        <i class="las la-qrcode"></i> @lang('Manage Devices')
                    </a>
                    <a href="{{ route('user.wa_web.send_message.create') }}" class="btn btn--base btn-shadow">
                        <i class="las la-paper-plane"></i> @lang('Instant Send')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="row gy-3 mb-4">
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Connected Devices')</span>
                            <h3 class="mt-2 mb-0">{{ $widget['connected_devices'] }} / {{ $widget['total_devices'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Web Messages Sent')</span>
                            <h3 class="mt-2 mb-0">{{ $widget['messages_sent'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Campaigns / Active Drips')</span>
                            <h3 class="mt-2 mb-0">{{ $widget['total_campaigns'] }} / {{ $widget['active_drips'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Web Contacts / Remaining Limit')</span>
                            <h3 class="mt-2 mb-0">{{ $widget['total_customers'] }} / {{ printLimit($user->wa_web_contact_limit) }}</h3>
                        </div>
                    </div>
                </div>
            </div>

            <div class="dashboard-table">
                <div class="dashboard-table__top">
                    <h5 class="dashboard-table__title mb-0">@lang('Connected Devices')</h5>
                </div>
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Phone Number')</th>
                            <th>@lang('Push Name')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Last Connected')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentDevices as $device)
                            <tr>
                                <td>{{ __($device->title) }}</td>
                                <td>{{ $device->phone_number ?? __('Pending') }}</td>
                                <td>{{ __($device->push_name ?? '-') }}</td>
                                <td>
                                    @if ($device->status === 'authenticated')
                                        <span class="badge badge--success">@lang('Connected')</span>
                                    @elseif ($device->status === 'connecting')
                                        <span class="badge badge--warning">@lang('Connecting')</span>
                                    @else
                                        <span class="badge badge--danger">@lang('Disconnected')</span>
                                    @endif
                                </td>
                                <td>{{ $device->last_connected_at ? showDateTime($device->last_connected_at) : '-' }}</td>
                            </tr>
                        @empty
                            @include('Template::partials.empty_message')
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
