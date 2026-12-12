@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Schedule automated broadcasts on normal WhatsApp devices. Remaining limit:')
                    <strong>{{ printLimit($user->wa_web_campaign_limit) }}</strong>
                </p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.campaigns.create') }}" class="btn btn--base btn-shadow">
                    <i class="las la-plus"></i> @lang('New Scheduled Campaign')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            {{-- KPI Cards --}}
            <div class="row gy-3 mb-4">
                <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Total')</span>
                    <h3 class="mt-1 mb-0">{{ $stats['total'] }}</h3>
                </div></div></div>
                <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Queued / Processing')</span>
                    <h3 class="mt-1 mb-0 text-info">{{ $stats['queued'] + $stats['processing'] }}</h3>
                </div></div></div>
                <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Paused')</span>
                    <h3 class="mt-1 mb-0 text-warning">{{ $stats['paused'] }}</h3>
                </div></div></div>
                <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Completed')</span>
                    <h3 class="mt-1 mb-0 text-success">{{ $stats['completed'] }}</h3>
                </div></div></div>
            </div>

            {{-- Search & Status Filter --}}
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.campaigns.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="label-two fs-12 mb-1">@lang('Search Title')</label>
                            <input type="text" name="search" value="{{ $search }}" class="form--control form-two" placeholder="@lang('Search scheduled campaign...')">
                        </div>
                        <div class="col-md-4">
                            <label class="label-two fs-12 mb-1">@lang('Status')</label>
                            <select name="status" class="form--control form-two">
                                <option value="">@lang('All')</option>
                                <option value="queued" @selected($status === 'queued')>@lang('Queued')</option>
                                <option value="processing" @selected($status === 'processing')>@lang('Processing')</option>
                                <option value="paused" @selected($status === 'paused')>@lang('Paused')</option>
                                <option value="completed" @selected($status === 'completed')>@lang('Completed')</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if ($search || $status)
                                <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Scheduled At')</th>
                            <th>@lang('Sent / Total')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($campaigns as $campaign)
                            <tr>
                                <td>
                                    <strong>{{ __($campaign->title) }}</strong>
                                    <div>
                                        <span class="badge badge--info fs-10">{{ strtoupper($campaign->message_type) }}</span>
                                        @if ($campaign->template)
                                            <span class="fs-12 text-muted ms-1">{{ __($campaign->template->title) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>{{ __($campaign->device->title ?? '-') }}</td>
                                <td>
                                    {{ showDateTime($campaign->scheduled_at) }}
                                    @if ($campaign->timezone)
                                        <div class="fs-11 text-muted">{{ $campaign->timezone }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-success fw-semibold">{{ $campaign->sent_count }}</span> / {{ $campaign->total_count }}
                                    @if ($campaign->failed_count > 0)
                                        <div class="fs-11 text-danger">{{ $campaign->failed_count }} @lang('failed')</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($campaign->status === 'completed')
                                        <span class="badge badge--success">@lang('Completed')</span>
                                    @elseif ($campaign->status === 'paused')
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @else
                                        <span class="badge badge--info">{{ __(ucfirst($campaign->status)) }}</span>
                                    @endif
                                    @if ($campaign->pause_reason)
                                        <div class="fs-11 text-danger mt-1" title="{{ $campaign->pause_reason }}">{{ strLimit($campaign->pause_reason, 36) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.campaigns.report', $campaign->id) }}" class="btn btn--info btn-sm">@lang('Report')</a>
                                        <a href="{{ route('user.wa_web.campaigns.edit', $campaign->id) }}" class="btn btn--base btn-sm">@lang('Edit')</a>
                                        @if ($campaign->failed_count > 0)
                                            <form action="{{ route('user.wa_web.campaigns.retry_failed', $campaign->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn--outline-base btn-sm" title="@lang('Retry Failed')">@lang('Retry')</button>
                                            </form>
                                        @endif
                                        @if ($campaign->status !== 'completed')
                                            <form action="{{ route('user.wa_web.campaigns.toggle', $campaign->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn--dark btn-sm">{{ $campaign->status === 'paused' ? __('Resume') : __('Pause') }}</button>
                                            </form>
                                        @endif
                                        <form action="{{ route('user.wa_web.campaigns.destroy', $campaign->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this scheduled campaign?')');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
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
