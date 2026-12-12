@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Mode:') <strong class="text-uppercase">{{ str_replace('_', ' ', $drip->drip_mode ?: 'daily_batch') }}</strong>
                    &bull; @lang('Quota:') <strong>{{ $drip->messages_per_day ?: 50 }}/day</strong>
                    &bull; @lang('Delay:') <strong>{{ $drip->delay_min ?: 5 }}-{{ $drip->delay_max ?: 15 }}s</strong>
                </p>
            </div>
            <div class="container-top__right">
                <div class="btn--group flex-wrap">
                    <a href="{{ route('user.wa_web.drip.edit', $drip->id) }}" class="btn btn--base btn-sm">
                        <i class="las la-edit"></i> @lang('Edit')
                    </a>

                    @if ($drip->is_processing)
                        <form action="{{ route('user.wa_web.drip.stop_batch', $drip->id) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn--danger btn-sm">
                                <i class="las la-stop-circle"></i> @lang('Stop Batch')
                            </button>
                        </form>
                        <form action="{{ route('user.wa_web.drip.force_unlock', $drip->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Clear processing lock? Only use if a background job stalled.')');">
                            @csrf
                            <button type="submit" class="btn btn--warning btn-sm">
                                <i class="las la-unlock"></i> @lang('Force Unlock')
                            </button>
                        </form>
                    @endif

                    @if ($drip->status !== 'completed')
                        <form action="{{ route('user.wa_web.drip.toggle', $drip->id) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn--dark btn-sm">
                                <i class="las {{ $drip->status === 'active' ? 'la-pause' : 'la-play' }}"></i>
                                {{ $drip->status === 'active' ? __('Pause') : __('Resume') }}
                            </button>
                        </form>
                        <form action="{{ route('user.wa_web.drip.force_run', $drip->id) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn--success btn-sm">
                                <i class="las la-bolt"></i> @lang('Run Batch Now')
                            </button>
                        </form>
                    @endif

                    @if ($progress['failed'] > 0 || $progress['partial'] > 0)
                        <form action="{{ route('user.wa_web.drip.resend_failed', $drip->id) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn--info btn-sm">
                                <i class="las la-redo"></i> @lang('Retry Failed / Partial')
                            </button>
                        </form>
                    @endif

                    <a href="{{ route('user.wa_web.drip.index') }}" class="btn btn--dark btn-sm">
                        <i class="las la-arrow-left"></i> @lang('All Drips')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @if ($drip->pause_reason)
                <div class="alert alert-warning d-flex align-items-center justify-content-between mb-4" id="waDripPauseBanner">
                    <div>
                        <strong><i class="las la-exclamation-triangle"></i> @lang('Pause / Safety Notice:')</strong>
                        <span id="waDripPauseText">{{ $drip->pause_reason }}</span>
                    </div>
                </div>
            @endif

            {{-- Progress Bar Card --}}
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                        <div>
                            <span class="fw-semibold">@lang('Overall Progress')</span>
                            <span id="waDripLiveStatusBadge" class="badge ms-2 {{ $drip->status === 'active' ? 'badge--success' : ($drip->status === 'completed' ? 'badge--info' : 'badge--warning') }}">
                                {{ strtoupper($drip->status) }}
                            </span>
                            <span id="waDripProcessingBadge" class="badge badge--warning ms-1 {{ $drip->is_processing ? '' : 'd-none' }}">
                                <i class="las la-spinner la-spin"></i> @lang('PROCESSING BATCH')
                            </span>
                        </div>
                        <div class="fs-13 text-muted">
                            @lang('Sent Today:') <strong id="waDripSentToday">{{ $progress['sent_today'] }}</strong> / {{ $progress['messages_per_day'] }}
                            &bull; <strong id="waDripPercentLabel">{{ $progress['progress_percent'] }}%</strong>
                        </div>
                    </div>
                    <div class="progress" style="height: 12px;">
                        <div class="progress-bar bg-success progress-bar-striped {{ $drip->is_processing ? 'progress-bar-animated' : '' }}"
                            id="waDripProgressBar" role="progressbar" style="width: {{ $progress['progress_percent'] }}%;"></div>
                    </div>
                </div>
            </div>

            {{-- KPI Breakdown --}}
            <div class="row gy-3 mb-4">
                <div class="col-lg-2 col-sm-4 col-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Total Recipients')</span>
                        <h4 class="mb-0 mt-1" id="kpiTotal">{{ $progress['total'] }}</h4>
                    </div></div>
                </div>
                <div class="col-lg-2 col-sm-4 col-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Delivered')</span>
                        <h4 class="mb-0 mt-1 text-success" id="kpiSent">{{ $progress['sent'] }}</h4>
                    </div></div>
                </div>
                <div class="col-lg-2 col-sm-4 col-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Partial (Msg #1 Only)')</span>
                        <h4 class="mb-0 mt-1 text-warning" id="kpiPartial">{{ $progress['partial'] }}</h4>
                    </div></div>
                </div>
                <div class="col-lg-2 col-sm-4 col-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Failed')</span>
                        <h4 class="mb-0 mt-1 text-danger" id="kpiFailed">{{ $progress['failed'] }}</h4>
                    </div></div>
                </div>
                <div class="col-lg-2 col-sm-4 col-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Pending')</span>
                        <h4 class="mb-0 mt-1 text-info" id="kpiPending">{{ $progress['pending'] }}</h4>
                    </div></div>
                </div>
                <div class="col-lg-2 col-sm-4 col-6">
                    <div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-12">@lang('Last Batch')</span>
                        <div class="fw-semibold fs-13 mt-2" id="kpiLastRun">{{ $drip->last_run_at ? showDateTime($drip->last_run_at) : '-' }}</div>
                    </div></div>
                </div>
            </div>

            {{-- Filter Tabs --}}
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <div class="btn-group btn-group-sm">
                    <a href="{{ route('user.wa_web.drip.show', $drip->id) }}" class="btn {{ $filterStatus === '' ? 'btn--base' : 'btn-outline-secondary' }}">@lang('All')</a>
                    <a href="{{ route('user.wa_web.drip.show', ['id' => $drip->id, 'status' => 'sent']) }}" class="btn {{ $filterStatus === 'sent' ? 'btn--base' : 'btn-outline-secondary' }}">@lang('Sent')</a>
                    <a href="{{ route('user.wa_web.drip.show', ['id' => $drip->id, 'status' => 'sent_partial']) }}" class="btn {{ $filterStatus === 'sent_partial' ? 'btn--base' : 'btn-outline-secondary' }}">@lang('Partial')</a>
                    <a href="{{ route('user.wa_web.drip.show', ['id' => $drip->id, 'status' => 'failed']) }}" class="btn {{ $filterStatus === 'failed' ? 'btn--base' : 'btn-outline-secondary' }}">@lang('Failed')</a>
                    <a href="{{ route('user.wa_web.drip.show', ['id' => $drip->id, 'status' => 'pending']) }}" class="btn {{ $filterStatus === 'pending' ? 'btn--base' : 'btn-outline-secondary' }}">@lang('Pending')</a>
                </div>
                <small class="text-muted"><i class="las la-sync"></i> @lang('Live status refreshes automatically every 5 seconds while active.')</small>
            </div>

            {{-- Recipient Delivery Log --}}
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Recipient')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Msg Breakdown & Device')</th>
                            <th>@lang('Scheduled / Sent At')</th>
                            <th>@lang('Error / Reason')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            @php
                                $rm = $item->response_meta ?? [];
                                $devTitle = !empty($rm['device_id']) && isset($deviceMap[$rm['device_id']])
                                    ? $deviceMap[$rm['device_id']]->title
                                    : null;
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ $item->recipient_phone }}</strong>
                                    @if ($item->recipient_name && $item->recipient_name !== $item->recipient_phone)
                                        <div class="fs-12 text-muted">{{ __($item->recipient_name) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if (in_array($item->status, ['sent', 'completed'], true))
                                        <span class="badge badge--success">{{ strtoupper($item->status) }}</span>
                                    @elseif ($item->status === 'sent_partial')
                                        <span class="badge badge--warning">@lang('SENT PARTIAL')</span>
                                    @elseif ($item->status === 'failed')
                                        <span class="badge badge--danger">@lang('FAILED')</span>
                                    @else
                                        <span class="badge badge--info">@lang('PENDING')</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($devTitle)
                                        <span class="badge badge--dark me-1">{{ __($devTitle) }}</span>
                                    @endif
                                    @if (!empty($rm['msg1_status']))
                                        <span class="fs-12">Msg1: <strong>{{ $rm['msg1_status'] }}</strong></span>
                                    @endif
                                    @if (!empty($rm['msg2_status']))
                                        <span class="fs-12 ms-2">Msg2: <strong>{{ $rm['msg2_status'] }}</strong></span>
                                    @endif
                                    @if (($drip->drip_mode ?: 'daily_batch') === 'sequence')
                                        <span class="fs-12 text-muted">@lang('Step') #{{ (int) $item->current_step + 1 }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($item->sent_at)
                                        <span>{{ showDateTime($item->sent_at) }}</span>
                                    @elseif ($item->next_send_at)
                                        <span class="text-muted">{{ showDateTime($item->next_send_at) }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>
                                    @if ($item->error_message)
                                        <span class="text-danger fs-12">{{ $item->error_message }}</span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($items->hasPages())
                    <div class="mt-3">{{ paginateLinks($items) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('script')
<script>
    (function () {
        const liveUrl = @json(route('user.wa_web.drip.live_status', $drip->id));
        let shouldPoll = @json($drip->status === 'active' || $drip->is_processing);

        function pollStatus() {
            if (!shouldPoll) return;
            fetch(liveUrl, { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : null)
                .then(data => {
                    if (!data || !data.success) return;
                    const p = data.progress || {};
                    document.getElementById('kpiTotal').textContent = p.total ?? 0;
                    document.getElementById('kpiSent').textContent = p.sent ?? 0;
                    document.getElementById('kpiPartial').textContent = p.partial ?? 0;
                    document.getElementById('kpiFailed').textContent = p.failed ?? 0;
                    document.getElementById('kpiPending').textContent = p.pending ?? 0;
                    document.getElementById('waDripSentToday').textContent = p.sent_today ?? 0;
                    document.getElementById('waDripPercentLabel').textContent = (p.progress_percent ?? 0) + '%';
                    document.getElementById('waDripProgressBar').style.width = (p.progress_percent ?? 0) + '%';
                    document.getElementById('waDripLiveStatusBadge').textContent = (data.status || '').toUpperCase();
                    if (data.last_run_at) {
                        document.getElementById('kpiLastRun').textContent = data.last_run_at;
                    }
                    const procBadge = document.getElementById('waDripProcessingBadge');
                    if (procBadge) procBadge.classList.toggle('d-none', !data.is_processing);

                    if (data.status !== 'active' && !data.is_processing) {
                        shouldPoll = false;
                    }
                })
                .catch(() => {});
        }

        if (shouldPoll) {
            setInterval(pollStatus, 5000);
        }
    })();
</script>
@endpush
