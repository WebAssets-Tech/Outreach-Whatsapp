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
                                <td>{{ __($campaign->title) }}</td>
                                <td>{{ __($campaign->device->title ?? '-') }}</td>
                                <td>{{ showDateTime($campaign->scheduled_at) }}</td>
                                <td>{{ $campaign->sent_count }} / {{ $campaign->total_count }}</td>
                                <td>
                                    @if ($campaign->status === 'completed')
                                        <span class="badge badge--success">@lang('Completed')</span>
                                    @elseif ($campaign->status === 'paused')
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @else
                                        <span class="badge badge--info">{{ __(ucfirst($campaign->status)) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.campaigns.report', $campaign->id) }}" class="btn btn--info btn-sm">@lang('Report')</a>
                                        @if ($campaign->status !== 'completed')
                                            <form action="{{ route('user.wa_web.campaigns.toggle', $campaign->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn--dark btn-sm">{{ $campaign->status === 'paused' ? __('Resume') : __('Pause') }}</button>
                                            </form>
                                        @endif
                                        <form action="{{ route('user.wa_web.campaigns.destroy', $campaign->id) }}" method="POST" class="d-inline">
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
