@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Dispatch bulk broadcasts with multi-device rotation, rich templates, anti-ban delays, and real-time live progress tracking.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.bulk_send.index') }}" class="btn btn--dark">
                    <i class="las la-undo"></i> @lang('Back')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <form id="waBulkSendForm" action="{{ route('user.wa_web.bulk_send.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row gy-4">
                    <div class="col-lg-7">
                        <div class="card custom--card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0"><i class="las la-mobile text--base me-1"></i> @lang('Batch Settings & Device Rotation')</h6>
                            </div>
                            <div class="card-body">
                                <div class="row gy-3">
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Batch Title (Optional)')</label>
                                            <input type="text" name="title" class="form--control form-two" placeholder="@lang('e.g. Flash Weekend Promo')">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Min Delay (s)')*</label>
                                            <input type="number" name="delay_min_sec" class="form--control form-two" value="3" min="1" max="60" required>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Max Delay (s)')*</label>
                                            <input type="number" name="delay_max_sec" class="form--control form-two" value="8" min="1" max="120" required>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label class="label-two">@lang('Select 1 or More Connected Devices (rotates round-robin when multiple selected)')*</label>
                                        <div class="row g-2">
                                            @forelse ($devices as $idx => $device)
                                                <div class="col-md-6">
                                                    <label class="border rounded p-2 d-flex align-items-center gap-2 w-100" style="cursor:pointer;">
                                                        <input type="checkbox" name="device_ids[]" value="{{ $device->id }}" @checked($idx === 0)>
                                                        <div>
                                                            <div class="fw-semibold fs-13">{{ __($device->title) }}</div>
                                                            <div class="fs-11 text-muted">{{ $device->phone_number }}</div>
                                                        </div>
                                                    </label>
                                                </div>
                                            @empty
                                                <div class="col-12 text-danger fs-13">@lang('No authenticated devices available. Connect a device first.')</div>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card custom--card mb-4">
                            <div class="card-header">
                                <h6 class="mb-0"><i class="las la-users text--base me-1"></i> @lang('Target Recipients')</h6>
                            </div>
                            <div class="card-body">
                                <div class="row gy-3">
                                    <div class="col-md-6">
                                        <label class="label-two">@lang('Select Web Groups (Multi-select)')</label>
                                        <select name="group_ids[]" class="form--control form-two" multiple size="4">
                                            @foreach ($groups as $g)
                                                <option value="{{ $g->id }}">{{ __($g->name) }} ({{ $g->customers_count }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="label-two">@lang('Upload CSV / Excel Contacts')</label>
                                            <input type="file" name="contact_file" accept=".csv,.txt,.xls,.xlsx" class="form--control form-two">
                                        </div>
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Manual Numbers / Name,Phone')</label>
                                            <textarea name="numbers" rows="3" class="form--control form-two" placeholder="Ahmed, 923001234567&#10;923011234567"></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card custom--card">
                            <div class="card-body">
                                <div class="form-group mb-3">
                                    <label class="label-two">@lang('Load Local Template (Optional)')</label>
                                    <select name="template_id" id="bulkTemplatePicker" class="form--control form-two">
                                        <option value="">@lang('-- Compose Custom Message --')</option>
                                        @foreach ($templates as $tpl)
                                            <option value="{{ $tpl->id }}">{{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]</option>
                                        @endforeach
                                    </select>
                                </div>

                                @include('Template::user.wa_web.partials.rich_composer', [
                                    'composerId'   => 'waBulkSendComposer',
                                    'previewId'    => 'waBulkSendPreview',
                                    'selectedType' => 'text',
                                    'metaValues'   => [],
                                ])

                                <div class="mt-4 d-flex gap-2">
                                    <button type="button" id="waBulkLiveRunBtn" class="btn btn--base btn-shadow flex-grow-1">
                                        <i class="las la-rocket"></i> @lang('Start Live Bulk Send (No Timeout)')
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="sticky-top" style="top: 85px; z-index: 1;">
                            @include('Template::user.wa_web.partials.phone_preview', [
                                'previewId'   => 'waBulkSendPreview',
                                'initialType' => 'text',
                                'initialMeta' => [],
                            ])
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Live Bulk Progress Runner Modal --}}
    <div class="modal fade" id="waBulkRunnerModal" data-bs-backdrop="static" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="las la-broadcast-tower text--base me-1"></i> @lang('Live Bulk Dispatch Progress')</h5>
                    <button type="button" class="btn-close d-none" id="waBulkModalCloseBtn" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-3"><div class="border rounded p-2"><div class="fs-11 text-muted">Total</div><strong id="blkTotal">0</strong></div></div>
                        <div class="col-3"><div class="border rounded p-2"><div class="fs-11 text-muted">Sent</div><strong class="text-success" id="blkSent">0</strong></div></div>
                        <div class="col-3"><div class="border rounded p-2"><div class="fs-11 text-muted">Failed</div><strong class="text-danger" id="blkFailed">0</strong></div></div>
                        <div class="col-3"><div class="border rounded p-2"><div class="fs-11 text-muted">Status</div><strong id="blkStatus">Running</strong></div></div>
                    </div>
                    <div class="progress mb-3" style="height: 10px;">
                        <div class="progress-bar bg-success progress-bar-striped progress-bar-animated" id="blkProgressBar" style="width: 0%;"></div>
                    </div>
                    <div class="table-responsive" style="max-height: 280px; overflow-y: auto;">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Phone</th><th>Device</th><th>Status</th><th>Details</th></tr></thead>
                            <tbody id="blkLiveRows"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn--danger btn-sm" id="waBulkStopBtn"><i class="las la-stop"></i> @lang('Stop Batch')</button>
                    <a href="{{ route('user.wa_web.bulk_send.index') }}" class="btn btn--info btn-sm d-none" id="waBulkReportLink"><i class="las la-eye"></i> @lang('View Report')</a>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const templatesMap = @json($templatesJson);
            let abortBulk = false;

            $('#waBulkSendForm').find('[name="template_id"]').on('change', function() {
                const tplId = $(this).val();
                if (tplId && templatesMap[tplId] && window.WaWebRichComposer?.instances?.waBulkSendComposer) {
                    window.WaWebRichComposer.instances.waBulkSendComposer.setTemplate(templatesMap[tplId]);
                }
            });

            const sleepMs = ms => new Promise(res => setTimeout(res, ms));

            $('#waBulkStopBtn').on('click', () => { abortBulk = true; $('#blkStatus').text('Stopping...'); });

            $('#waBulkLiveRunBtn').on('click', async function() {
                const btn = $(this);
                const formEl = document.getElementById('waBulkSendForm');
                const fd = new FormData(formEl);

                btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> Preparing...');
                abortBulk = false;

                try {
                    const prepRes = await fetch(@json(route('user.wa_web.bulk_send.prepare')), {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
                        body: fd
                    });
                    const prep = await prepRes.json();
                    if (!prepRes.ok || !prep.success) {
                        notify('error', prep.message || 'Validation failed.');
                        btn.prop('disabled', false).html('<i class="las la-rocket"></i> Start Live Bulk Send (No Timeout)');
                        return;
                    }

                    const modal = new bootstrap.Modal(document.getElementById('waBulkRunnerModal'));
                    $('#blkTotal').text(prep.total);
                    $('#blkSent').text(0);
                    $('#blkFailed').text(0);
                    $('#blkStatus').text('Sending...');
                    $('#blkProgressBar').css('width', '0%');
                    $('#blkLiveRows').empty();
                    $('#waBulkReportLink').attr('href', prep.show_url).addClass('d-none');
                    $('#waBulkModalCloseBtn').addClass('d-none');
                    $('#waBulkStopBtn').removeClass('d-none');
                    modal.show();

                    for (let i = 0; i < prep.total; i++) {
                        if (abortBulk) {
                            $('#blkStatus').text('Stopped');
                            break;
                        }
                        if (i > 0) {
                            const waitSec = Math.floor(Math.random() * (prep.delay_max - prep.delay_min + 1)) + prep.delay_min;
                            $('#blkStatus').text(`Waiting ${waitSec}s...`);
                            await sleepMs(waitSec * 1000);
                            if (abortBulk) { $('#blkStatus').text('Stopped'); break; }
                        }

                        $('#blkStatus').text(`Sending ${i + 1}/${prep.total}...`);
                        const rec = prep.recipients[i];
                        const stepRes = await fetch(prep.send_next_url, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                                'Content-Type': 'application/json',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ index: i })
                        });
                        const step = await stepRes.json();

                        $('#blkSent').text(step.sent ?? 0);
                        $('#blkFailed').text(step.failed ?? 0);
                        const pct = Math.min(100, Math.round(((i + 1) / prep.total) * 100));
                        $('#blkProgressBar').css('width', pct + '%');

                        const badge = step.item_status === 'sent'
                            ? '<span class="badge badge--success">Sent</span>'
                            : '<span class="badge badge--danger">Failed</span>';
                        $('#blkLiveRows').prepend(`<tr>
                            <td>${rec.phone}</td>
                            <td>${step.device_title || '-'}</td>
                            <td>${badge}</td>
                            <td class="text-danger fs-12">${step.error || '-'}</td>
                        </tr>`);

                        if (step.ban_detected) {
                            $('#blkStatus').text('Auto-Paused (Safety)');
                            notify('warning', 'Rate limit or session alert detected. Batch paused automatically.');
                            break;
                        }
                    }

                    if (!abortBulk && $('#blkStatus').text().startsWith('Sending')) {
                        $('#blkStatus').text('Completed');
                    }
                } catch (err) {
                    notify('error', err.message || 'Network error.');
                } finally {
                    $('#waBulkStopBtn').addClass('d-none');
                    $('#waBulkReportLink').removeClass('d-none');
                    $('#waBulkModalCloseBtn').removeClass('d-none');
                    $('#blkProgressBar').removeClass('progress-bar-animated');
                    btn.prop('disabled', false).html('<i class="las la-rocket"></i> Start Live Bulk Send (No Timeout)');
                }
            });
        })(jQuery);
    </script>
@endpush
