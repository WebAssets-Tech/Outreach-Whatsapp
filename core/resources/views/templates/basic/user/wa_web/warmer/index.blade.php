@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Exchange automated warm-up messages between 2 or more linked devices.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#warmerModal">
                    <i class="las la-plus"></i> @lang('New Warmer')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Interval')</th>
                            <th>@lang('Sent / Daily Limit')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($warmers as $warmer)
                            <tr>
                                <td>{{ __($warmer->title) }}</td>
                                <td>{{ $warmer->interval_minutes }} @lang('min')</td>
                                <td>{{ $warmer->sent_today }} / {{ $warmer->daily_limit }}</td>
                                <td>
                                    @if ($warmer->is_active)
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <form action="{{ route('user.wa_web.warmer.run_now', $warmer->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--info btn-sm">@lang('Run Now')</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.warmer.toggle', $warmer->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $warmer->is_active ? __('Pause') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.warmer.destroy', $warmer->id) }}" method="POST" class="d-inline">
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
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="warmerModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Create Number Warmer')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.warmer.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Title')</label><input type="text" name="title" class="form--control form-two" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Select 2+ Connected Devices')</label>
                            <select name="device_ids[]" class="form--control form-two select2" multiple required>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option> @endforeach
                            </select>
                        </div>
                        <div class="form-group"><label class="label-two">@lang('Interval (Minutes)')</label><input type="number" name="interval_minutes" class="form--control form-two" value="30" min="1" required></div>
                        <div class="form-group"><label class="label-two">@lang('Daily Limit')</label><input type="number" name="daily_limit" class="form--control form-two" value="20" min="1" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Warm-up Messages (one per line)')</label>
                            <textarea name="messages_text" rows="4" class="form--control form-two" required>Hey, how is it going?
All good here! How about you?
Just checking in for today's update.</textarea>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Warmer')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
