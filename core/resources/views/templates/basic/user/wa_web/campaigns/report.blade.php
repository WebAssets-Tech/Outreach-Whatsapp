@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Sent:') {{ $campaign->sent_count }} | @lang('Failed:') {{ $campaign->failed_count }} | @lang('Total:') {{ $campaign->total_count }}
                </p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    @if ($campaign->failed_count > 0)
                        <form action="{{ route('user.wa_web.campaigns.retry_failed', $campaign->id) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn--base btn-sm">
                                <i class="las la-redo"></i> @lang('Retry Failed')
                            </button>
                        </form>
                    @endif
                    @if ($campaign->is_processing)
                        <form action="{{ route('user.wa_web.campaigns.force_unlock', $campaign->id) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn--warning btn-sm">@lang('Force Unlock')</button>
                        </form>
                    @endif
                    <a href="{{ route('user.wa_web.campaigns.edit', $campaign->id) }}" class="btn btn--info btn-sm"><i class="las la-edit"></i> @lang('Edit')</a>
                    <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark btn-sm"><i class="las la-undo"></i> @lang('Back')</a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @if ($campaign->pause_reason)
                <div class="alert alert-warning mb-3">
                    <strong><i class="las la-exclamation-triangle"></i> @lang('Safety / Pause Notice:')</strong> {{ $campaign->pause_reason }}
                </div>
            @endif

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Recipient')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Sent At')</th>
                            <th>@lang('Error')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td>
                                    <strong>{{ $item->recipient_phone }}</strong>
                                    @if ($item->recipient_name && $item->recipient_name !== $item->recipient_phone)
                                        <div class="fs-12 text-muted">{{ __($item->recipient_name) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($item->status === 'sent')
                                        <span class="badge badge--success">@lang('Sent')</span>
                                    @elseif ($item->status === 'failed')
                                        <span class="badge badge--danger">@lang('Failed')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Pending')</span>
                                    @endif
                                </td>
                                <td>{{ $item->sent_at ? showDateTime($item->sent_at) : '-' }}</td>
                                <td class="text-danger fs-12">{{ __($item->error_message ?? '-') }}</td>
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
