@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Multi-keyword automated responses with full template, media, location, and poll support.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.auto_replies.create') }}" class="btn btn--base btn-shadow">
                    <i class="las la-plus"></i> @lang('New Auto Reply')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="row gy-3 mb-4">
                <div class="col-md-4"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Total Rules')</span>
                    <h3 class="mt-1 mb-0">{{ $stats['total'] }}</h3>
                </div></div></div>
                <div class="col-md-4"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Active')</span>
                    <h3 class="mt-1 mb-0 text-success">{{ $stats['active'] }}</h3>
                </div></div></div>
                <div class="col-md-4"><div class="card custom--card"><div class="card-body">
                    <span class="text-muted fs-14">@lang('Disabled')</span>
                    <h3 class="mt-1 mb-0 text-warning">{{ $stats['inactive'] }}</h3>
                </div></div></div>
            </div>

            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.auto_replies.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="label-two fs-12 mb-1">@lang('Search')</label>
                            <input type="text" name="search" value="{{ $search }}" class="form--control form-two" placeholder="@lang('Keyword or reply text...')">
                        </div>
                        <div class="col-md-3">
                            <label class="label-two fs-12 mb-1">@lang('Device')</label>
                            <select name="device_id" class="form--control form-two">
                                <option value="">@lang('All Devices')</option>
                                @foreach ($devices as $dev)
                                    <option value="{{ $dev->id }}" @selected($deviceId == $dev->id)>{{ __($dev->title) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="label-two fs-12 mb-1">@lang('Status')</label>
                            <select name="status" class="form--control form-two">
                                <option value="">@lang('All')</option>
                                <option value="active" @selected($status === 'active')>@lang('Active')</option>
                                <option value="inactive" @selected($status === 'inactive')>@lang('Disabled')</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if ($search || $deviceId || $status)
                                <a href="{{ route('user.wa_web.auto_replies.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Keywords')</th>
                            <th>@lang('Match Type')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Reply Payload')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($autoReplies as $rule)
                            <tr>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach ($rule->resolvedKeywords() as $kw)
                                            <span class="badge badge--dark">{{ $kw }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td><span class="badge badge--info">{{ strtoupper($rule->match_type) }}</span></td>
                                <td>{{ __($rule->device->title ?? __('All Devices')) }}</td>
                                <td>
                                    <span class="badge badge--primary fs-10 me-1">{{ strtoupper($rule->message_type ?: 'text') }}</span>
                                    @if ($rule->template)
                                        <strong>{{ __($rule->template->title) }}</strong>
                                    @else
                                        {{ strLimit($rule->reply_text, 55) }}
                                    @endif
                                </td>
                                <td>
                                    @if ($rule->is_active)
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Disabled')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.auto_replies.edit', $rule->id) }}" class="btn btn--base btn-sm">
                                            <i class="las la-edit"></i> @lang('Edit')
                                        </a>
                                        <form action="{{ route('user.wa_web.auto_replies.toggle', $rule->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $rule->is_active ? __('Disable') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.auto_replies.destroy', $rule->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this auto-reply rule?')');">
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
                @if ($autoReplies->hasPages())
                    <div class="mt-3">{{ paginateLinks($autoReplies) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
