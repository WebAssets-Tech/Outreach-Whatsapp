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
                <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark"><i class="las la-undo"></i> @lang('Back')</a>
            </div>
        </div>

        <div class="dashboard-container__body">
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
                                <td>{{ $item->recipient_phone }}</td>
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
                                <td>{{ __($item->error_message ?? '-') }}</td>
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
