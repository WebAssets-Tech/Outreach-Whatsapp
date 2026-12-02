@php
    $isFullyConnected = !empty($waServer['connected']) && !empty($waServer['api_authenticated']);
    $isAuthMismatch   = !empty($waServer['connected']) && empty($waServer['api_authenticated']);
    $dotTone          = $isFullyConnected ? 'success' : ($isAuthMismatch ? 'warning' : 'danger');
    $statusLabel      = $isFullyConnected ? __('Connected') : ($isAuthMismatch ? __('Auth Mismatch') : __('Disconnected'));
    $compact          = $compact ?? false;
@endphp

<x-admin.ui.card>
    <x-admin.ui.card.header class="flex-between gap-2 flex-wrap">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <span class="wa-pulse-dot wa-pulse-dot--{{ $dotTone }}" aria-hidden="true"></span>
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h4 class="card-title mb-0">@lang('WhatsApp Server Status')</h4>
                    <span class="badge badge--{{ $dotTone }}">{{ $statusLabel }}</span>
                </div>
                @if ($compact)
                    <small class="text--secondary">
                        <code>{{ $waServer['server_url'] }}</code>
                        @if ($waServer['latency_ms'] !== null)
                            · {{ $waServer['latency_ms'] }} ms
                        @endif
                        · {{ count($waServer['live_sessions'] ?? []) }} @lang('Active Session(s)')
                        · {{ $waServer['devices']['authenticated'] ?? 0 }}/{{ $waServer['devices']['total'] ?? 0 }} @lang('Linked Devices Authenticated')
                    </small>
                @else
                    <small class="text--secondary">@lang('Live connectivity check for the Node.js Baileys microservice, active sessions, and 24/7 health-check cron.')</small>
                @endif
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if ($compact)
                <a href="{{ route('admin.system.info') }}" class="btn btn-outline--primary btn-sm">
                    <i class="las la-info-circle me-1"></i> @lang('Details')
                </a>
            @else
                <a href="{{ route('admin.system.info') }}" class="btn btn-outline--primary btn-sm">
                    <i class="las la-sync me-1"></i> @lang('Refresh')
                </a>
            @endif
            @if (auth('admin')->user()?->can('view application info'))
                <form method="POST" action="{{ route('admin.system.wa.check') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn--primary btn-sm">
                        <i class="fas fa-heartbeat me-1"></i> @lang('Check Sessions Now')
                    </button>
                </form>
            @endif
        </div>
    </x-admin.ui.card.header>

    @unless ($compact)
        <x-admin.ui.card.body>
            <div class="row g-4">
                <div class="col-xl-6 col-lg-12">
                    <ul class="list-group list-group-flush info-list">
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="fab fa-whatsapp text--{{ $dotTone }} fs-18"></i>
                                <span class="text--secondary">@lang('Server Connection')</span>
                            </span>
                            <span class="fw-500">
                                @if (!empty($waServer['connected']))
                                    <span class="text--success">@lang('Online')</span>
                                    @if ($waServer['latency_ms'] !== null)
                                        <small class="text--secondary">({{ $waServer['latency_ms'] }} ms)</small>
                                    @endif
                                @else
                                    <span class="text--danger">@lang('Offline / Unreachable')</span>
                                @endif
                            </span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-link text--primary fs-18"></i>
                                <span class="text--secondary">@lang('Server URL')</span>
                            </span>
                            <span class="fw-500"><code>{{ $waServer['server_url'] }}</code></span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-key text--info fs-18"></i>
                                <span class="text--secondary">@lang('API Authentication')</span>
                            </span>
                            <span class="fw-500">
                                @if ($isFullyConnected)
                                    <span class="text--success">@lang('Verified')</span>
                                @elseif ($isAuthMismatch)
                                    <span class="text--warning">{{ $waServer['message'] }}</span>
                                @else
                                    <span class="text--danger">@lang('Unavailable')</span>
                                @endif
                            </span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-server text--secondary fs-18"></i>
                                <span class="text--secondary">@lang('Server Response')</span>
                            </span>
                            <span class="fw-500 text-end" style="max-width: 60%;">{{ strLimit($waServer['message'] ?? '', 90) }}</span>
                        </li>
                    </ul>
                </div>
                <div class="col-xl-6 col-lg-12">
                    <ul class="list-group list-group-flush info-list">
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-broadcast-tower text--success fs-18"></i>
                                <span class="text--secondary">@lang('Active Node Sessions')</span>
                            </span>
                            <span class="fw-500">
                                {{ count($waServer['live_sessions'] ?? []) }}
                                @if (!empty($waServer['live_sessions']))
                                    <small class="text--secondary ms-1">({{ implode(', ', array_slice($waServer['live_sessions'], 0, 3)) }}{{ count($waServer['live_sessions']) > 3 ? '...' : '' }})</small>
                                @endif
                            </span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-mobile-alt text--primary fs-18"></i>
                                <span class="text--secondary">@lang('Linked WA Devices')</span>
                            </span>
                            <span class="fw-500">
                                <span class="text--success">{{ $waServer['devices']['authenticated'] ?? 0 }} @lang('Authenticated')</span>
                                @if (($waServer['devices']['connecting'] ?? 0) > 0)
                                    · <span class="text--warning">{{ $waServer['devices']['connecting'] }} @lang('Reviving')</span>
                                @endif
                                @if (($waServer['devices']['disconnected'] ?? 0) > 0)
                                    · <span class="text--danger">{{ $waServer['devices']['disconnected'] }} @lang('Disconnected')</span>
                                @endif
                            </span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-clock text--info fs-18"></i>
                                <span class="text--secondary">@lang('Last Session Health Check')</span>
                            </span>
                            <span class="fw-500">
                                @if (!empty($waServer['devices']['last_check_at']))
                                    {{ $waServer['devices']['last_check_at']->diffForHumans() }}
                                    <small class="text--secondary">({{ showDateTime($waServer['devices']['last_check_at'], 'd M, h:i A') }})</small>
                                @else
                                    <span class="text--secondary">@lang('Not checked yet')</span>
                                @endif
                            </span>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap ps-0">
                            <span class="flex-align gap-2">
                                <i class="las la-redo-alt text--warning fs-18"></i>
                                <span class="text--secondary">@lang('24/7 Health Check Cron')</span>
                            </span>
                            <span class="fw-500">
                                @if (!empty($waServer['cron_job']))
                                    @if ($waServer['cron_job']->is_running)
                                        <span class="text--success">@lang('Active')</span>
                                    @else
                                        <span class="text--danger">@lang('Paused')</span>
                                    @endif
                                    <small class="text--secondary">(@lang('Next'): {{ showDateTime($waServer['cron_job']->next_run, 'd M, h:i A') }})</small>
                                @else
                                    <span class="text--warning">@lang('Not Registered')</span>
                                @endif
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </x-admin.ui.card.body>
    @endunless
</x-admin.ui.card>

@pushOnce('style')
    <style>
        .wa-pulse-dot {
            position: relative;
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .wa-pulse-dot::after {
            content: '';
            position: absolute;
            inset: -4px;
            border-radius: 50%;
            opacity: 0.55;
            animation: waServerPulse 1.6s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        .wa-pulse-dot--success, .wa-pulse-dot--success::after { background-color: #28c76f; }
        .wa-pulse-dot--warning, .wa-pulse-dot--warning::after { background-color: #ff9f43; }
        .wa-pulse-dot--danger,  .wa-pulse-dot--danger::after  { background-color: #ea5455; }
        @keyframes waServerPulse {
            0%   { transform: scale(0.8); opacity: 0.7; }
            75%, 100% { transform: scale(2); opacity: 0; }
        }
    </style>
@endPushOnce
