@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('History of immediate bulk broadcasts dispatched through WhatsApp Web.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.bulk_send.create') }}" class="btn btn--base btn-shadow">
                    <i class="las la-plus"></i> @lang('New Bulk Send')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <div class="dashboard-table__top">
                    <h5 class="dashboard-table__title mb-0">@lang('Bulk Send Logs')</h5>
                </div>
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Total')</th>
                            <th>@lang('Sent / Failed')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Date')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td>{{ __($log->title) }}</td>
                                <td>{{ __($log->device->title ?? '-') }}</td>
                                <td>{{ $log->total }}</td>
                                <td><span class="badge badge--success">{{ $log->sent }}</span> / <span class="badge badge--danger">{{ $log->failed }}</span></td>
                                <td><span class="badge badge--primary">{{ __(ucfirst($log->status)) }}</span></td>
                                <td>{{ showDateTime($log->created_at) }}</td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($logs->hasPages())
                    <div class="mt-3">{{ paginateLinks($logs) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
