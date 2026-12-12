@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Inspect the live WhatsApp rendering and reuse this template across messages and campaigns.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.send_message.create', ['template_id' => $template->id]) }}" class="btn btn--success btn-shadow">
                        <i class="las la-paper-plane"></i> @lang('Send Single Message')
                    </a>
                    <a href="{{ route('user.wa_web.templates.edit', $template->id) }}" class="btn btn--base btn-shadow">
                        <i class="las la-edit"></i> @lang('Edit')
                    </a>
                    <a href="{{ route('user.wa_web.templates.index') }}" class="btn btn--dark">
                        <i class="las la-arrow-left"></i> @lang('Back')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="row gy-4">
                <div class="col-lg-7">
                    <div class="card custom--card mb-4">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h6 class="mb-0">@lang('Template Details')</h6>
                            <div class="d-flex gap-2">
                                <span class="badge badge--info text-uppercase">{{ strtoupper($template->type) }}</span>
                                @if (($template->status ?: 'active') === 'active')
                                    <span class="badge badge--success">@lang('Active')</span>
                                @else
                                    <span class="badge badge--warning">@lang('Inactive')</span>
                                @endif
                            </div>
                        </div>
                        <div class="card-body">
                            <table class="table table-borderless mb-0">
                                <tbody>
                                    <tr>
                                        <th style="width: 180px;">@lang('Title')</th>
                                        <td><strong>{{ __($template->title) }}</strong></td>
                                    </tr>
                                    <tr>
                                        <th>@lang('Message Type')</th>
                                        <td class="text-capitalize">{{ $template->type }}</td>
                                    </tr>
                                    @if (!empty($meta['body']) || !empty($meta['caption']))
                                        <tr>
                                            <th>{{ $template->type === 'text' ? __('Body') : __('Caption') }}</th>
                                            <td class="white-space-pre-line">{!! nl2br(e($meta['body'] ?? $meta['caption'] ?? '')) !!}</td>
                                        </tr>
                                    @endif
                                    @if (!empty($meta['media_url']))
                                        <tr>
                                            <th>@lang('Attached Media')</th>
                                            <td>
                                                <a href="{{ $meta['media_url'] }}" target="_blank" class="btn btn-sm btn--outline-base">
                                                    <i class="las la-external-link-alt"></i> {{ $meta['document_name'] ?? basename($meta['media_path']) }}
                                                </a>
                                            </td>
                                        </tr>
                                    @endif
                                    @if ($template->type === 'video')
                                        <tr>
                                            <th>@lang('GIF Playback')</th>
                                            <td>{{ !empty($meta['gifPlayback']) ? __('Enabled') : __('Disabled') }}</td>
                                        </tr>
                                    @endif
                                    @if ($template->type === 'audio')
                                        <tr>
                                            <th>@lang('Voice Note (PTT)')</th>
                                            <td>{{ !empty($meta['ptt']) ? __('Yes') : __('No') }}</td>
                                        </tr>
                                    @endif
                                    @if ($template->type === 'location')
                                        <tr>
                                            <th>@lang('Coordinates')</th>
                                            <td><code>{{ $meta['latitude'] ?? '' }}, {{ $meta['longitude'] ?? '' }}</code></td>
                                        </tr>
                                    @endif
                                    @if ($template->type === 'poll')
                                        <tr>
                                            <th>@lang('Poll Question')</th>
                                            <td><strong>{{ $meta['poll_name'] ?? '' }}</strong> (@lang('Max selectable:') {{ $meta['selectable_count'] ?? 1 }})</td>
                                        </tr>
                                        <tr>
                                            <th>@lang('Poll Options')</th>
                                            <td>
                                                <ul class="mb-0 ps-3">
                                                    @foreach ($meta['poll_values'] ?? [] as $opt)
                                                        <li>{{ $opt }}</li>
                                                    @endforeach
                                                </ul>
                                            </td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <th>@lang('Detected Shortcodes')</th>
                                        <td>
                                            @forelse ($template->variables ?? [] as $var)
                                                <span class="badge badge--dark me-1">{{ '{' . $var . '}' }}</span>
                                            @empty
                                                <span class="text-muted">@lang('None')</span>
                                            @endforelse
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>@lang('Last Updated')</th>
                                        <td>{{ showDateTime($template->updated_at) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-lg-5">
                    @include('Template::user.wa_web.partials.phone_preview', [
                        'previewId'   => 'waShowTemplatePreview',
                        'initialType' => $template->type,
                        'initialMeta' => $meta,
                    ])
                </div>
            </div>
        </div>
    </div>
@endsection
