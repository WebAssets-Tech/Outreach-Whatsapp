@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.apps.index') }}" class="btn btn--dark"><i class="las la-undo"></i> @lang('Back')</a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Recipient')</th>
                            <th>@lang('Message')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Date')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td>{{ $log->recipient_phone }}</td>
                                <td>{{ strLimit($log->message, 60) }}</td>
                                <td><span class="badge badge--{{ $log->status === 'sent' ? 'success' : 'danger' }}">{{ strtoupper($log->status) }}</span></td>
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
