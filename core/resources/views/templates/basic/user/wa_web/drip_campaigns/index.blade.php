@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Automate multi-step follow-up sequences across hours or days.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.drip.create') }}" class="btn btn--base btn-shadow">
                    <i class="las la-plus"></i> @lang('New Drip Campaign')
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
                            <th>@lang('Recipients')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($drips as $drip)
                            <tr>
                                <td>{{ __($drip->title) }}</td>
                                <td>{{ __($drip->device->title ?? '-') }}</td>
                                <td>{{ $drip->items_count }}</td>
                                <td>
                                    @if ($drip->status === 'active')
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @elseif ($drip->status === 'completed')
                                        <span class="badge badge--primary">@lang('Completed')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <form action="{{ route('user.wa_web.drip.toggle', $drip->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $drip->status === 'active' ? __('Pause') : __('Activate') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.drip.force_run', $drip->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--info btn-sm">@lang('Run Now')</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.drip.resend_failed', $drip->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--warning btn-sm">@lang('Retry Failed')</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.drip.destroy', $drip->id) }}" method="POST" class="d-inline">
                                            @csrf @method('DELETE') <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($drips->hasPages())
                    <div class="mt-3">{{ paginateLinks($drips) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
