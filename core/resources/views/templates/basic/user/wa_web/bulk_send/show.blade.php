@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Sent:') <strong class="text-success">{{ $log->sent }}</strong> |
                    @lang('Failed:') <strong class="text-danger">{{ $log->failed }}</strong> |
                    @lang('Total:') <strong>{{ $log->total }}</strong>
                </p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.bulk_send.index') }}" class="btn btn--dark"><i class="las la-arrow-left"></i> @lang('Back')</a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Recipient')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Time')</th>
                            <th>@lang('Error')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($results as $row)
                            <tr>
                                <td>
                                    <strong>{{ $row['phone'] ?? '-' }}</strong>
                                    @if (!empty($row['name']) && $row['name'] !== ($row['phone'] ?? ''))
                                        <div class="fs-12 text-muted">{{ $row['name'] }}</div>
                                    @endif
                                </td>
                                <td>{{ $row['device_title'] ?? '-' }}</td>
                                <td>
                                    @if (($row['status'] ?? '') === 'sent')
                                        <span class="badge badge--success">@lang('Sent')</span>
                                    @else
                                        <span class="badge badge--danger">@lang('Failed')</span>
                                    @endif
                                </td>
                                <td>{{ $row['at'] ?? '-' }}</td>
                                <td class="text-danger fs-12">{{ $row['error'] ?? '-' }}</td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
