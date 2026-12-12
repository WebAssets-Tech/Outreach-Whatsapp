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
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Type & Devices')</th>
                            <th>@lang('Total')</th>
                            <th>@lang('Sent / Failed')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Date')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td>
                                    <a href="{{ route('user.wa_web.bulk_send.show', $log->id) }}" class="fw-semibold text-decoration-none">
                                        {{ __($log->title) }}
                                    </a>
                                </td>
                                <td>
                                    <span class="badge badge--info text-uppercase">{{ $log->message_type ?: ($log->payload['type'] ?? 'text') }}</span>
                                    <div class="fs-12 text-muted mt-1">
                                        @if (is_array($log->device_ids) && count($log->device_ids) > 1)
                                            {{ count($log->device_ids) }} @lang('Devices (Rotated)')
                                        @else
                                            {{ __($log->device->title ?? '-') }}
                                        @endif
                                    </div>
                                </td>
                                <td>{{ $log->total }}</td>
                                <td><span class="badge badge--success">{{ $log->sent }}</span> / <span class="badge badge--danger">{{ $log->failed }}</span></td>
                                <td><span class="badge badge--primary">{{ __(ucfirst($log->status)) }}</span></td>
                                <td>{{ showDateTime($log->created_at) }}</td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.bulk_send.show', $log->id) }}" class="btn btn--info btn-sm">
                                            <i class="las la-eye"></i> @lang('Report')
                                        </a>
                                        <form action="{{ route('user.wa_web.bulk_send.destroy', $log->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this batch log?')');">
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
                @if ($logs->hasPages())
                    <div class="mt-3">{{ paginateLinks($logs) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
