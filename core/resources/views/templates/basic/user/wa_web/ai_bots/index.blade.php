@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Build and manage your WhatsApp Web AI persona bots, reply tuning, context memory, and device routing.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.ai_bots.credentials.index') }}" class="btn btn--dark">
                        <i class="las la-key"></i> @lang('Manage AI API Keys')
                    </a>
                    <a href="{{ route('user.wa_web.ai_bots.create') }}" class="btn btn--base btn-shadow">
                        <i class="las la-plus"></i> @lang('Create AI Bot')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Bot Persona')</th>
                            <th>@lang('Tone & Language')</th>
                            <th>@lang('Provider & Tuning')</th>
                            <th>@lang('WA Web Device & Trigger')</th>
                            <th>@lang('Replies')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bots as $bot)
                            @php
                                $traits    = $bot->personality_traits ?? [];
                                $toneLabel = \App\Models\AiBot::TONES[$bot->tone] ?? ucfirst($bot->tone);
                                $runtime   = $bot->resolveRuntimeConfig();
                                $provLabel = $providers[$runtime['provider']]['label'] ?? strtoupper($runtime['provider']);
                            @endphp
                            <tr>
                                <td>
                                    <strong>{{ __($bot->name) }}</strong>
                                    @if ($bot->is_default)
                                        <span class="badge badge--primary ms-1">@lang('Default')</span>
                                    @endif
                                    @if ($bot->role)
                                        <div class="text-muted fs-12">{{ __($bot->role) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge badge--info">{{ __($toneLabel) }}</span>
                                    <div class="text-muted fs-12 mt-1">{{ __($traits['language'] ?? 'Auto') }}</div>
                                </td>
                                <td>
                                    <div>
                                        <strong>{{ $provLabel }}</strong>
                                        <code class="ms-1">{{ $runtime['model'] }}</code>
                                    </div>
                                    <div class="text-muted fs-12">
                                        Temp {{ number_format((float) $bot->temperature, 2) }}
                                        &bull; {{ $bot->context_memory_limit }} @lang('turns')
                                        &bull; {{ $bot->max_tokens }} @lang('tokens')
                                    </div>
                                </td>
                                <td>
                                    @if ($bot->waDevice)
                                        <div class="fs-13"><i class="las la-qrcode text--info"></i> {{ __($bot->waDevice->title) }}</div>
                                    @else
                                        <div class="fs-13 text-muted">@lang('All WA Web Devices (Default)')</div>
                                    @endif
                                    <span class="badge badge--dark mt-1">{{ ucfirst($bot->trigger_mode) }}</span>
                                </td>
                                <td>{{ $bot->total_replies }}</td>
                                <td>
                                    @if ($bot->status)
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.ai_bots.playground', $bot->id) }}" class="btn btn--info btn-sm">
                                            <i class="las la-comments"></i> @lang('Test')
                                        </a>
                                        <a href="{{ route('user.wa_web.ai_bots.edit', $bot->id) }}" class="btn btn--base btn-sm">
                                            <i class="las la-edit"></i> @lang('Edit')
                                        </a>
                                        <form action="{{ route('user.wa_web.ai_bots.status', $bot->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn--dark btn-sm">{{ $bot->status ? __('Pause') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.ai_bots.duplicate', $bot->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn--outline-base btn-sm">@lang('Clone')</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.ai_bots.destroy', $bot->id) }}" method="POST" class="d-inline no-submit-loader" onsubmit="return confirm('@lang('Delete this AI Persona Bot?')')">
                                            @csrf
                                            @method('DELETE')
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
                @if ($bots->hasPages())
                    <div class="mt-3">{{ paginateLinks($bots) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
