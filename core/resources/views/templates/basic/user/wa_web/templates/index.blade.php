@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Create reusable rich WhatsApp Web templates (Text, Image, Video/GIF, Audio, Document, Location, Poll) without Meta approval.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.templates.create') }}" class="btn btn--base btn-shadow">
                    <i class="las la-plus"></i> @lang('New Template')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            {{-- KPI Cards --}}
            <div class="row gy-3 mb-4">
                <div class="col-md-4">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Total Templates')</span>
                            <h3 class="mt-2 mb-0">{{ $stats['total'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Active')</span>
                            <h3 class="mt-2 mb-0 text-success">{{ $stats['active'] }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Inactive')</span>
                            <h3 class="mt-2 mb-0 text-warning">{{ $stats['inactive'] }}</h3>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Filter Bar --}}
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.templates.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="label-two fs-12 mb-1">@lang('Search')</label>
                            <input type="text" name="search" value="{{ $search }}" class="form--control form-two" placeholder="@lang('Search by title or message content...')">
                        </div>
                        <div class="col-md-3">
                            <label class="label-two fs-12 mb-1">@lang('Message Type')</label>
                            <select name="type" class="form--control form-two">
                                <option value="">@lang('All Types')</option>
                                @foreach (\App\Services\WaWeb\TemplatePayloadBuilder::SUPPORTED_TYPES as $t)
                                    <option value="{{ $t }}" @selected($type === $t)>{{ ucfirst($t) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="label-two fs-12 mb-1">@lang('Status')</label>
                            <select name="status" class="form--control form-two">
                                <option value="">@lang('All')</option>
                                <option value="active" @selected($status === 'active')>@lang('Active')</option>
                                <option value="inactive" @selected($status === 'inactive')>@lang('Inactive')</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if ($search || $type || $status)
                                <a href="{{ route('user.wa_web.templates.index') }}" class="btn btn--dark" title="@lang('Reset')"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Type')</th>
                            <th>@lang('Preview')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Updated')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($templates as $tpl)
                            @php
                                $meta = $tpl->resolvedMeta();
                                $previewText = $meta['body'] ?? $meta['caption'] ?? $tpl->body ?? '';
                                if ($tpl->type === 'poll') {
                                    $previewText = 'Poll: ' . ($meta['poll_name'] ?? '');
                                } elseif ($tpl->type === 'location') {
                                    $previewText = 'Lat: ' . ($meta['latitude'] ?? '') . ', Lng: ' . ($meta['longitude'] ?? '');
                                }
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('user.wa_web.templates.show', $tpl->id) }}" class="fw-semibold text-decoration-none">
                                        {{ __($tpl->title) }}
                                    </a>
                                    @if (!empty($meta['media_url']))
                                        <div class="fs-12 text-muted"><i class="las la-paperclip"></i> {{ $meta['document_name'] ?? __('Media Attached') }}</div>
                                    @endif
                                </td>
                                <td><span class="badge badge--info">{{ strtoupper($tpl->type) }}</span></td>
                                <td>{{ strLimit($previewText, 65) ?: __('Media / Structured payload') }}</td>
                                <td>
                                    <form action="{{ route('user.wa_web.templates.toggle', $tpl->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="badge border-0 {{ ($tpl->status ?: 'active') === 'active' ? 'badge--success' : 'badge--warning' }}" style="cursor:pointer;">
                                            {{ ($tpl->status ?: 'active') === 'active' ? __('Active') : __('Inactive') }}
                                        </button>
                                    </form>
                                </td>
                                <td>{{ diffForHumans($tpl->updated_at) }}</td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.templates.show', $tpl->id) }}" class="btn btn--info btn-sm" title="@lang('View & Preview')">
                                            <i class="las la-eye"></i> @lang('View')
                                        </a>
                                        <a href="{{ route('user.wa_web.templates.edit', $tpl->id) }}" class="btn btn--base btn-sm" title="@lang('Edit Template')">
                                            <i class="las la-edit"></i> @lang('Edit')
                                        </a>
                                        <form action="{{ route('user.wa_web.templates.destroy', $tpl->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this template permanently?')');">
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
                @if ($templates->hasPages())
                    <div class="mt-3">{{ paginateLinks($templates) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
