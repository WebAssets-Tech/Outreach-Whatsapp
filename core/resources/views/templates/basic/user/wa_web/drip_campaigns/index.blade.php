@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Automate daily anti-ban drip batches, device & template rotation, follow-ups, and multi-day sequences.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.drip.create') }}" class="btn btn--base btn-shadow">
                    <i class="las la-plus"></i> @lang('New Drip Campaign')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            {{-- KPI Cards --}}
            <div class="row gy-3 mb-4">
                <div class="col-md-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Total Drips')</span>
                            <h3 class="mt-2 mb-0">{{ $stats['total'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Active')</span>
                            <h3 class="mt-2 mb-0 text-success">{{ $stats['active'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Paused')</span>
                            <h3 class="mt-2 mb-0 text-warning">{{ $stats['paused'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Completed')</span>
                            <h3 class="mt-2 mb-0 text-info">{{ $stats['completed'] }}</h3>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Filter Bar --}}
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.drip.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="label-two fs-12 mb-1">@lang('Search Title')</label>
                            <input type="text" name="search" value="{{ $search }}" class="form--control form-two" placeholder="@lang('Search drip campaign title...')">
                        </div>
                        <div class="col-md-4">
                            <label class="label-two fs-12 mb-1">@lang('Status')</label>
                            <select name="status" class="form--control form-two">
                                <option value="">@lang('All Statuses')</option>
                                <option value="active" @selected($status === 'active')>@lang('Active')</option>
                                <option value="paused" @selected($status === 'paused')>@lang('Paused')</option>
                                <option value="completed" @selected($status === 'completed')>@lang('Completed')</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if ($search || $status)
                                <a href="{{ route('user.wa_web.drip.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Campaign')</th>
                            <th>@lang('Engine & Quota')</th>
                            <th>@lang('Progress')</th>
                            <th>@lang('Next Run')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($campaigns as $camp)
                            @php
                                $total    = max(0, (int) $camp->items_count);
                                $done     = (int) $camp->sent_count + (int) $camp->partial_count + (int) $camp->failed_count;
                                $pct      = $total > 0 ? min(100, (int) round(($done / $total) * 100)) : 0;
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('user.wa_web.drip.show', $camp->id) }}" class="fw-semibold text-decoration-none">
                                        {{ __($camp->title) }}
                                    </a>
                                    <div class="fs-12 text-muted mt-1">
                                        @if ($camp->is_device_rotation && !empty($camp->device_ids))
                                            <i class="las la-sync text-info"></i> {{ count($camp->device_ids) }} @lang('Devices (Rotation)')
                                        @else
                                            <i class="las la-mobile"></i> {{ __($camp->device->title ?? 'Device') }}
                                        @endif
                                        @if ($camp->has_second_message)
                                            &bull; <span class="badge badge--dark">+2nd Msg</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge--info text-uppercase">{{ str_replace('_', ' ', $camp->drip_mode ?: 'daily_batch') }}</span>
                                    <div class="fs-12 text-muted mt-1">
                                        {{ $camp->messages_per_day ?: 50 }}/day &bull; {{ $camp->delay_min ?: 5 }}-{{ $camp->delay_max ?: 15 }}s delay
                                    </div>
                                </td>
                                <td style="min-width: 170px;">
                                    <div class="d-flex justify-content-between fs-12 mb-1">
                                        <span>{{ $camp->sent_count }}/{{ $total }} @lang('sent')</span>
                                        <span class="fw-semibold">{{ $pct }}%</span>
                                    </div>
                                    <div class="progress" style="height: 6px;">
                                        <div class="progress-bar bg-success" style="width: {{ $pct }}%;"></div>
                                    </div>
                                    @if ($camp->failed_count > 0 || $camp->partial_count > 0)
                                        <div class="fs-11 text-danger mt-1">
                                            @if ($camp->partial_count > 0) {{ $camp->partial_count }} @lang('partial') @endif
                                            @if ($camp->failed_count > 0) {{ $camp->failed_count }} @lang('failed') @endif
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    {{ $camp->next_run_at ? showDateTime($camp->next_run_at) : '-' }}
                                    @if ($camp->is_processing)
                                        <div class="fs-11 text-warning"><i class="las la-spinner la-spin"></i> @lang('Running batch')</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($camp->status === 'active')
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @elseif ($camp->status === 'completed')
                                        <span class="badge badge--info">@lang('Completed')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @endif
                                    @if ($camp->pause_reason)
                                        <div class="fs-11 text-danger mt-1" title="{{ $camp->pause_reason }}">{{ strLimit($camp->pause_reason, 36) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.drip.show', $camp->id) }}" class="btn btn--info btn-sm" title="@lang('Track Live')">
                                            <i class="las la-chart-line"></i> @lang('Track')
                                        </a>
                                        <a href="{{ route('user.wa_web.drip.edit', $camp->id) }}" class="btn btn--base btn-sm" title="@lang('Edit')">
                                            <i class="las la-edit"></i>
                                        </a>
                                        @if ($camp->is_processing)
                                            <form action="{{ route('user.wa_web.drip.stop_batch', $camp->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn--danger btn-sm" title="@lang('Stop Running Batch')">
                                                    <i class="las la-stop"></i>
                                                </button>
                                            </form>
                                        @endif
                                        @if ($camp->status !== 'completed')
                                            <form action="{{ route('user.wa_web.drip.toggle', $camp->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn--dark btn-sm" title="{{ $camp->status === 'active' ? __('Pause') : __('Resume') }}">
                                                    <i class="las {{ $camp->status === 'active' ? 'la-pause' : 'la-play' }}"></i>
                                                </button>
                                            </form>
                                        @endif
                                        <form action="{{ route('user.wa_web.drip.destroy', $camp->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this drip campaign and all its logs?')');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn--danger btn-sm"><i class="las la-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($campaigns->hasPages())
                    <div class="mt-3">{{ paginateLinks($campaigns) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
