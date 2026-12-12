@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Manage your standalone QR-linked WhatsApp numbers, campaigns, drips, leads, and automation.')</p>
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
            {{-- KPI Cards --}}
            <div class="row gy-3 mb-4">
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Connected Devices')</span>
                        <h3 class="mt-2 mb-0">{{ $widget['connected_devices'] }} / {{ $widget['total_devices'] }}</h3>
                    </div></div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Messages (Out / In)')</span>
                        <h3 class="mt-2 mb-0">{{ $widget['messages_sent'] }} / {{ $widget['messages_inbound'] }}</h3>
                    </div></div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Templates / Active Drips')</span>
                        <h3 class="mt-2 mb-0">{{ $widget['total_templates'] }} / {{ $widget['active_drips'] }}</h3>
                    </div></div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Web Contacts / Remaining Limit')</span>
                        <h3 class="mt-2 mb-0">{{ $widget['total_customers'] }} / {{ printLimit($user->wa_web_contact_limit) }}</h3>
                    </div></div>
                </div>
            </div>

            {{-- Analytics Chart & Active Drip Feeds --}}
            <div class="row gy-4 mb-4">
                <div class="col-lg-8">
                    <div class="card custom--card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h6 class="mb-0"><i class="las la-chart-area text--base me-1"></i> @lang('WhatsApp Web Traffic & Drip Delivery')</h6>
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('user.wa_web.overview', ['days' => 7]) }}" class="btn {{ $days === 7 ? 'btn--base' : 'btn-outline-secondary' }}">7d</a>
                                <a href="{{ route('user.wa_web.overview', ['days' => 14]) }}" class="btn {{ $days === 14 ? 'btn--base' : 'btn-outline-secondary' }}">14d</a>
                                <a href="{{ route('user.wa_web.overview', ['days' => 30]) }}" class="btn {{ $days === 30 ? 'btn--base' : 'btn-outline-secondary' }}">30d</a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div id="waOverviewTrafficChart" style="min-height: 290px;"></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card custom--card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h6 class="mb-0"><i class="las la-stream text--base me-1"></i> @lang('Recent Drip Progress')</h6>
                            <a href="{{ route('user.wa_web.drip.index') }}" class="fs-12 text-decoration-underline">@lang('View All')</a>
                        </div>
                        <div class="card-body">
                            @forelse ($activeDrips as $drip)
                                @php $pct = $drip->items_count > 0 ? min(100, (int) round(($drip->sent_count / $drip->items_count) * 100)) : 0; @endphp
                                <div class="mb-3 pb-2 border-bottom">
                                    <div class="d-flex justify-content-between fs-13 mb-1">
                                        <a href="{{ route('user.wa_web.drip.show', $drip->id) }}" class="fw-semibold text-truncate text-decoration-none" style="max-width: 180px;">{{ __($drip->title) }}</a>
                                        <span class="badge {{ $drip->status === 'active' ? 'badge--success' : 'badge--warning' }} fs-10">{{ strtoupper($drip->status) }}</span>
                                    </div>
                                    <div class="progress mb-1" style="height: 6px;">
                                        <div class="progress-bar bg-success" style="width: {{ $pct }}%;"></div>
                                    </div>
                                    <div class="fs-11 text-muted">{{ $drip->sent_count }} / {{ $drip->items_count }} @lang('delivered') ({{ $pct }}%)</div>
                                </div>
                            @empty
                                <div class="text-center text-muted py-4 fs-13">
                                    @lang('No active drip campaigns yet.')
                                    <div class="mt-2"><a href="{{ route('user.wa_web.drip.create') }}" class="btn btn-sm btn--outline-base">@lang('Create Drip Campaign')</a></div>
                                </div>
                            @endforelse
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

@push('script-lib')
    <script src="{{ asset('assets/admin/js/apexcharts.min.js') }}"></script>
@endpush

@push('script')
    <script>
        (function() {
            const el = document.getElementById('waOverviewTrafficChart');
            if (!el || typeof ApexCharts === 'undefined') return;

            const chart = new ApexCharts(el, {
                series: [
                    { name: 'Outbound Sent', data: @json($outboundSeries) },
                    { name: 'Inbound Replies', data: @json($inboundSeries) },
                    { name: 'Drip Deliveries', data: @json($dripSentSeries) }
                ],
                chart: { type: 'area', height: 290, toolbar: { show: false } },
                colors: ['#fd7412', '#28c76f', '#00cfe8'],
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 2 },
                xaxis: { categories: @json($chartCategories) },
                tooltip: { shared: true }
            });
            chart.render();
        })();
    </script>
@endpush
