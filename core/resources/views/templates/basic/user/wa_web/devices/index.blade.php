@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Link normal WhatsApp numbers via QR Code or Pairing Code. Remaining device slots:')
                    <strong>{{ printLimit($user->wa_web_device_limit) }}</strong>
                </p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <form action="{{ route('user.wa_web.devices.health_check') }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn--dark">
                            <i class="las la-heartbeat"></i> @lang('Check Health Now')
                        </button>
                    </form>
                    <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#connectDeviceModal">
                        <i class="las la-qrcode"></i> @lang('Connect Device')
                    </button>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @if (isset($deviceStats))
                <div class="row gy-3 mb-4">
                    <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Total Devices')</span>
                        <h3 class="mt-1 mb-0">{{ $deviceStats['total'] }}</h3>
                    </div></div></div>
                    <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Connected')</span>
                        <h3 class="mt-1 mb-0 text-success">{{ $deviceStats['authenticated'] }}</h3>
                    </div></div></div>
                    <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Connecting')</span>
                        <h3 class="mt-1 mb-0 text-warning">{{ $deviceStats['connecting'] }}</h3>
                    </div></div></div>
                    <div class="col-md-3 col-6"><div class="card custom--card"><div class="card-body">
                        <span class="text-muted fs-14">@lang('Disconnected')</span>
                        <h3 class="mt-1 mb-0 text-danger">{{ $deviceStats['disconnected'] }}</h3>
                    </div></div></div>
                </div>
            @endif
            <div class="dashboard-table">
                <div class="dashboard-table__top">
                    <h5 class="dashboard-table__title mb-0">@lang('All Linked Devices')</h5>
                </div>
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Phone Number')</th>
                            <th>@lang('Session ID')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Last Connected')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($devices as $device)
                            @php
                                $hasQr = $device->qr_code && str_starts_with($device->qr_code, 'data:image/');
                            @endphp
                            <tr data-device-id="{{ $device->id }}"
                                data-device-status="{{ $device->status }}"
                                data-status-url="{{ route('user.wa_web.devices.status', $device->id) }}"
                                data-restart-url="{{ route('user.wa_web.devices.restart', $device->id) }}">
                                <td>{{ __($device->title) }}</td>
                                <td>{{ $device->phone_number ?? __('Waiting for scan') }}</td>
                                <td><code>{{ $device->session_id }}</code></td>
                                <td class="deviceStatusCell">
                                    @if ($device->status === 'authenticated')
                                        <span class="badge badge--success">@lang('Connected')</span>
                                    @elseif ($device->status === 'connecting')
                                        <span class="badge badge--warning">@lang('Connecting')</span>
                                    @else
                                        <span class="badge badge--danger">@lang('Disconnected')</span>
                                    @endif
                                    @if ($device->last_health_check_at)
                                        <div class="text-muted fs-12 mt-1">
                                            @lang('Checked') {{ $device->last_health_check_at->diffForHumans() }}
                                        </div>
                                    @endif
                                </td>
                                <td>{{ $device->last_connected_at ? showDateTime($device->last_connected_at) : '-' }}</td>
                                <td>
                                    <div class="btn--group">
                                        @if ($device->status === 'authenticated')
                                            <a href="{{ route('user.wa_web.chats.index', ['device_id' => $device->id]) }}"
                                                class="btn btn--base btn-sm">
                                                <i class="las la-comments"></i> @lang('Open Chat')
                                            </a>
                                        @elseif ($hasQr)
                                            <button type="button" class="btn btn--info btn-sm showQrBtn"
                                                data-id="{{ $device->id }}"
                                                data-qr="{{ $device->qr_code }}"
                                                data-restart-url="{{ route('user.wa_web.devices.restart', $device->id) }}">
                                                <i class="las la-qrcode"></i> @lang('Scan QR')
                                            </button>
                                        @else
                                            <button type="button" class="btn btn--info btn-sm reconnectQrBtn"
                                                data-id="{{ $device->id }}"
                                                data-restart-url="{{ route('user.wa_web.devices.restart', $device->id) }}">
                                                <i class="las la-qrcode"></i> @lang('Scan QR')
                                            </button>
                                        @endif
                                        <button type="button" class="btn btn--outline-base btn-sm syncSettingsBtn"
                                            data-action="{{ route('user.wa_web.devices.settings', $device->id) }}"
                                            data-title="{{ __($device->title) }}"
                                            data-auto-sync="{{ $device->auto_sync_enabled ? 1 : 0 }}"
                                            data-chats-limit="{{ $device->sync_chats_limit ?? 5 }}"
                                            data-download-messages="{{ $device->sync_download_messages ? 1 : 0 }}"
                                            data-messages-limit="{{ $device->sync_messages_limit ?? 10 }}">
                                            <i class="las la-cog"></i> @lang('Sync Config')
                                        </button>
                                        @if ($device->status === 'authenticated')
                                            <form action="{{ route('user.wa_web.devices.logout', $device->id) }}" method="POST"
                                                class="d-inline no-submit-loader waDeviceConfirmForm"
                                                data-confirm="@lang('Log out this WhatsApp device? Its synced chats will remain stored until you reconnect or delete the device.')">
                                                @csrf
                                                <button type="submit" class="btn btn--warning btn-sm">@lang('Logout')</button>
                                            </form>
                                        @endif
                                        <form action="{{ route('user.wa_web.devices.restart', $device->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn--dark btn-sm">@lang('Restart')</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.devices.destroy', $device->id) }}" method="POST"
                                            class="d-inline no-submit-loader waDeviceConfirmForm"
                                            data-confirm="@lang('Delete this device along with all of its synced chats and messages?')">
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
                @if ($devices->hasPages())
                    <div class="mt-3">{{ paginateLinks($devices) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="connectDeviceModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('Connect WhatsApp Device')</h5>
                        <p class="modal-subtitle">@lang('Scan the QR code from WhatsApp → Linked Devices.')</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="connectDeviceForm" class="no-submit-loader">
                        @csrf
                        <div class="form-group">
                            <label class="label-two">@lang('Device Name')</label>
                            <input type="text" name="title" class="form--control form-two" placeholder="@lang('e.g. Sales Support Line')" required>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Connection Method')</label>
                            <select name="type_auth" id="typeAuthSelect" class="form--control form-two">
                                <option value="qr">@lang('QR Code Scan')</option>
                                <option value="code">@lang('8-Digit Pairing Code')</option>
                            </select>
                        </div>
                        <div class="form-group d-none" id="pairingPhoneWrap">
                            <label class="label-two">@lang('Phone Number (with country code)')</label>
                            <input type="text" name="phone_number" class="form--control form-two" placeholder="e.g. 923001234567">
                        </div>
                        <div class="border rounded p-3 mb-3">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="connectAutoSync" name="auto_sync_enabled" value="1">
                                <label class="form-check-label fw-semibold" for="connectAutoSync">
                                    @lang('Auto-download chats upon scan')
                                </label>
                            </div>
                            <small class="text-muted d-block mb-2">@lang('Keep disabled to stay lightweight and pull only chosen chats later via Sync Chats.')</small>
                            <div class="row g-2" id="connectSyncLimitRow">
                                <div class="col-6">
                                    <label class="form-label fs-13">@lang('Chats to sync')</label>
                                    <input type="number" name="sync_chats_limit" class="form--control form-two" value="5" min="1" max="50">
                                </div>
                                <div class="col-6">
                                    <label class="form-label fs-13">@lang('Messages per chat')</label>
                                    <input type="number" name="sync_messages_limit" class="form--control form-two" value="10" min="1" max="50">
                                </div>
                            </div>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="connectDownloadMsgs" name="sync_download_messages" value="1" checked>
                                <label class="form-check-label fs-13" for="connectDownloadMsgs">
                                    @lang('Include previous messages when syncing chats')
                                </label>
                            </div>
                        </div>
                        <button type="submit" class="btn btn--base btn-shadow w-100" id="generateQrBtn">
                            <i class="las la-qrcode"></i> @lang('Generate QR / Code')
                        </button>
                    </form>

                    <div id="qrResultBox" class="text-center mt-4 d-none">
                        <div id="qrLoadingSpinner" class="py-4 d-none">
                            <div class="spinner-border text--base" role="status"></div>
                        </div>
                        <img id="qrImagePreview" src="" alt="QR Code" class="img-fluid rounded border p-2 d-none">
                        <div id="pairingCodeBox" class="alert alert--info d-none mt-2">
                            <strong id="pairingCodeText"></strong>
                        </div>
                        <p class="text-muted mt-2 mb-0" id="qrStatusText">@lang('Waiting for WhatsApp scan...')</p>
                        <button type="button" id="regenerateQrBtn" class="btn btn--info btn-sm mt-3 d-none">
                            <i class="las la-redo-alt"></i> @lang('Generate Fresh QR Code')
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="syncSettingsModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('Device Sync Settings')</h5>
                        <p class="modal-subtitle" id="syncModalDeviceName">-</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="syncSettingsForm">
                        @csrf
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="editAutoSync" name="auto_sync_enabled" value="1">
                            <label class="form-check-label fw-semibold" for="editAutoSync">
                                @lang('Automatically sync history on connect')
                            </label>
                            <small class="d-block text-muted">@lang('Live incoming & outgoing messages always arrive in real time even when disabled.')</small>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Default Recent Chats to Sync')</label>
                            <input type="number" name="sync_chats_limit" id="editChatsLimit" class="form--control form-two" min="1" max="50" required>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="editDownloadMessages" name="sync_download_messages" value="1">
                            <label class="form-check-label fw-semibold" for="editDownloadMessages">
                                @lang('Download previous messages during sync')
                            </label>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Previous Messages Per Chat')</label>
                            <input type="number" name="sync_messages_limit" id="editMessagesLimit" class="form--control form-two" min="1" max="50" required>
                        </div>
                        <button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Sync Settings')</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            let pollTimer = null;
            let pollStartTimer = null;
            let activeRestartUrl = null;
            let activeDeviceId = null;
            let pollGraceRemaining = 0;

            $('#connectDeviceForm').find('[name="type_auth"]').on('change', function() {
                $('#pairingPhoneWrap').toggleClass('d-none', $(this).val() !== 'code');
            });

            function setQrPreview(qr) {
                if (typeof qr === 'string' && qr.startsWith('data:image/')) {
                    $('#qrLoadingSpinner').addClass('d-none');
                    $('#regenerateQrBtn').addClass('d-none');
                    $('#qrImagePreview').attr('src', qr).removeClass('d-none');
                }
            }

            function pollOnce(deviceId) {
                const statusUrl = "{{ route('user.wa_web.devices.status', ':id') }}".replace(':id', deviceId);
                return $.get(statusUrl, function(res) {
                    if (res.qr_code) {
                        pollGraceRemaining = 0;
                        setQrPreview(res.qr_code);
                        $('#qrStatusText').text("@lang('Waiting for WhatsApp scan...')");
                    }
                    if (res.status === 'authenticated') {
                        if (pollTimer) clearInterval(pollTimer);
                        $('#qrLoadingSpinner').addClass('d-none');
                        $('#regenerateQrBtn').addClass('d-none');
                        $('#qrStatusText').text("@lang('Connected! Reloading...')");
                        setTimeout(() => window.location.reload(), 800);
                    } else if (res.status === 'disconnected') {
                        if (pollGraceRemaining > 0) {
                            pollGraceRemaining--;
                            return;
                        }
                        if (pollTimer) clearInterval(pollTimer);
                        $('#qrLoadingSpinner').addClass('d-none');
                        $('#qrImagePreview').addClass('d-none').attr('src', '');
                        $('#qrStatusText').text("@lang('Session expired or disconnected. Click below to generate a fresh QR code.')");
                        if (activeRestartUrl) {
                            $('#regenerateQrBtn').removeClass('d-none');
                        }
                    } else {
                        pollGraceRemaining = 0;
                    }
                });
            }

            function startStatusPoll(deviceId, restartUrl, delayMs, gracePolls) {
                if (pollTimer) clearInterval(pollTimer);
                if (pollStartTimer) clearTimeout(pollStartTimer);
                activeDeviceId = deviceId;
                activeRestartUrl = restartUrl || null;
                pollGraceRemaining = gracePolls || 0;

                const begin = function() {
                    pollOnce(deviceId);
                    pollTimer = setInterval(function() {
                        pollOnce(deviceId);
                    }, 2500);
                };

                if (delayMs && delayMs > 0) {
                    pollStartTimer = setTimeout(begin, delayMs);
                } else {
                    begin();
                }
            }

            function openQrModalWaitForDevice(deviceId, restartUrl, deferPolling) {
                if (pollTimer) clearInterval(pollTimer);
                if (pollStartTimer) clearTimeout(pollStartTimer);
                activeDeviceId = deviceId;
                activeRestartUrl = restartUrl || null;
                $('#connectDeviceForm').addClass('d-none');
                $('#qrResultBox').removeClass('d-none');
                $('#pairingCodeBox').addClass('d-none');
                $('#qrImagePreview').addClass('d-none').attr('src', '');
                $('#regenerateQrBtn').addClass('d-none');
                $('#qrLoadingSpinner').removeClass('d-none');
                $('#qrStatusText').text("@lang('Generating QR code, please wait...')");
                $('#connectDeviceModal').modal('show');
                if (!deferPolling) {
                    startStatusPoll(deviceId, restartUrl, 1200, 3);
                }
            }

            function triggerRestartAndOpenQr(deviceId, restartUrl) {
                openQrModalWaitForDevice(deviceId, restartUrl, true);
                $.post(restartUrl, { _token: "{{ csrf_token() }}" })
                    .done(function(res) {
                        if (res.status === 'error') {
                            $('#qrLoadingSpinner').addClass('d-none');
                            $('#qrStatusText').text(res.message?.[0] || "@lang('Unable to start session.')");
                            $('#regenerateQrBtn').removeClass('d-none');
                            return;
                        }
                        if (res.data?.has_credentials) {
                            $('#qrStatusText').text("@lang('Reconnecting saved WhatsApp session (no QR needed)...')");
                        }
                        startStatusPoll(deviceId, restartUrl, 1200, 3);
                    })
                    .fail(function(xhr) {
                        $('#qrLoadingSpinner').addClass('d-none');
                        $('#qrStatusText').text(xhr.responseJSON?.message?.[0] || "@lang('Unable to reach WhatsApp Web server.')");
                        $('#regenerateQrBtn').removeClass('d-none');
                    });
            }

            $('#connectDeviceForm').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#generateQrBtn');
                const origHtml = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + "@lang('Generating...')");

                $.post("{{ route('user.wa_web.devices.store') }}", $(this).serialize())
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Failed to create session');
                            return;
                        }
                        $('#qrResultBox').removeClass('d-none');
                        $('#qrLoadingSpinner').addClass('d-none');
                        $('#regenerateQrBtn').addClass('d-none');
                        $('#qrStatusText').text("@lang('Waiting for WhatsApp scan...')");
                        if (res.data?.qrcode) {
                            setQrPreview(res.data.qrcode);
                            $('#pairingCodeBox').addClass('d-none');
                        } else if (res.data?.pairing_code) {
                            $('#pairingCodeText').text(res.data.pairing_code);
                            $('#pairingCodeBox').removeClass('d-none');
                            $('#qrImagePreview').addClass('d-none').attr('src', '');
                        }
                        if (res.data?.device?.id) {
                            startStatusPoll(res.data.device.id, null);
                        }
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Server error');
                    })
                    .always(function() {
                        $btn.prop('disabled', false).html(origHtml);
                    });
            });

            $(document).on('click', '.showQrBtn', function() {
                const deviceId = $(this).data('id');
                const restartUrl = $(this).data('restart-url');
                $('#connectDeviceForm').addClass('d-none');
                $('#qrResultBox').removeClass('d-none');
                $('#pairingCodeBox').addClass('d-none');
                $('#regenerateQrBtn').addClass('d-none');
                $('#qrLoadingSpinner').addClass('d-none');
                $('#qrStatusText').text("@lang('Waiting for WhatsApp scan...')");
                setQrPreview($(this).data('qr'));
                $('#connectDeviceModal').modal('show');
                startStatusPoll(deviceId, restartUrl);
            });

            $(document).on('click', '.reconnectQrBtn', function() {
                triggerRestartAndOpenQr($(this).data('id'), $(this).data('restart-url'));
            });

            $('#regenerateQrBtn').on('click', function() {
                if (activeDeviceId && activeRestartUrl) {
                    triggerRestartAndOpenQr(activeDeviceId, activeRestartUrl);
                }
            });

            $('#connectDeviceModal').on('hidden.bs.modal', function() {
                if (pollTimer) clearInterval(pollTimer);
                if (pollStartTimer) clearTimeout(pollStartTimer);
                pollGraceRemaining = 0;
                activeDeviceId = null;
                activeRestartUrl = null;
                $('#connectDeviceForm').removeClass('d-none');
                $('#qrResultBox').addClass('d-none');
                $('#qrLoadingSpinner').addClass('d-none');
                $('#regenerateQrBtn').addClass('d-none');
                $('#qrImagePreview').addClass('d-none').attr('src', '');
                $('#pairingCodeBox').addClass('d-none');
            });

            $('.syncSettingsBtn').on('click', function() {
                const $btn = $(this);
                const $syncForm = $('#syncSettingsForm');
                $syncForm.attr('action', $btn.data('action'));
                $('#syncModalDeviceName').text($btn.data('title'));
                $syncForm.find('[name="auto_sync_enabled"]').prop('checked', Number($btn.data('auto-sync')) === 1);
                $syncForm.find('[name="sync_chats_limit"]').val($btn.data('chats-limit'));
                $syncForm.find('[name="sync_download_messages"]').prop('checked', Number($btn.data('download-messages')) === 1);
                $syncForm.find('[name="sync_messages_limit"]').val($btn.data('messages-limit'));
                $('#syncSettingsModal').modal('show');
            });

            $('.waDeviceConfirmForm').on('submit', function(e) {
                const msg = $(this).data('confirm');
                if (msg && !confirm(msg)) {
                    e.preventDefault();
                    return false;
                }
            });

            // Auto-open QR modal if page just returned from Restart on an unlinked device
            const pollOnLoadId = {{ (int) session('poll_device_id', 0) }};
            const pollHasCreds = {{ session('poll_has_creds') ? 'true' : 'false' }};
            if (pollOnLoadId > 0 && !pollHasCreds) {
                const $row = $('tr[data-device-id="' + pollOnLoadId + '"]');
                if ($row.length) {
                    openQrModalWaitForDevice(pollOnLoadId, $row.data('restart-url'));
                }
            }

            // Live status refresh for any row stuck on "connecting"
            setInterval(function() {
                if ($('#connectDeviceModal').hasClass('show')) return;
                $('tr[data-device-status="connecting"]').each(function() {
                    const $tr = $(this);
                    const url = $tr.data('status-url');
                    const deviceId = $tr.data('device-id');
                    const restartUrl = $tr.data('restart-url');
                    if (!url) return;

                    $.get(url, function(res) {
                        if (res.status === 'authenticated') {
                            window.location.reload();
                        } else if (res.status === 'disconnected') {
                            $tr.attr('data-device-status', 'disconnected');
                            $tr.find('.deviceStatusCell').html('<span class="badge badge--danger">@lang('Disconnected')</span>');
                        } else if (res.qr_code) {
                            const $qrBtn = $tr.find('.reconnectQrBtn');
                            if ($qrBtn.length) {
                                $qrBtn.removeClass('reconnectQrBtn')
                                    .addClass('showQrBtn')
                                    .attr('data-qr', res.qr_code)
                                    .data('qr', res.qr_code)
                                    .attr('data-id', deviceId)
                                    .attr('data-restart-url', restartUrl);
                            }
                        }
                    });
                });
            }, 4000);
        })(jQuery);
    </script>
@endpush
