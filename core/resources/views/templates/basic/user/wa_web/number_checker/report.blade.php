@extends($activeTemplate . 'layouts.master')
@section('content')
    @php
        $percent = $check->total_count > 0 ? round(($check->checked_count / $check->total_count) * 100) : 0;
        $hasPending = $check->checked_count < $check->total_count && $check->status !== 'failed';
    @endphp
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Device:') <strong>{{ __($check->device->title ?? '-') }}</strong> |
                    @lang('Status:')
                    <span id="scanStatusBadge" class="badge {{ $check->status === 'completed' ? 'badge--success' : ($check->status === 'failed' ? 'badge--danger' : 'badge--info') }}">
                        {{ __(ucfirst($check->status)) }}
                    </span>
                </p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    @if ($check->checked_count < $check->total_count)
                        <button type="button" id="runBatchBtn" class="btn btn--base btn-shadow">
                            <i class="las la-play"></i> @lang('Scan Next Batch')
                        </button>
                    @endif
                    @if ($check->valid_count > 0)
                        <button type="button" class="btn btn--info btn-shadow" data-bs-toggle="modal" data-bs-target="#saveToGroupModal">
                            <i class="las la-user-plus"></i> @lang('Save Valid to Group')
                        </button>
                    @endif
                    <a href="{{ route('user.wa_web.number_checker.export', ['id' => $check->id, 'filter' => $filter, 'format' => 'csv']) }}" class="btn btn--dark">
                        <i class="las la-file-csv"></i> @lang('Export CSV')
                    </a>
                    <a href="{{ route('user.wa_web.number_checker.export', ['id' => $check->id, 'filter' => $filter, 'format' => 'xlsx']) }}" class="btn btn--dark">
                        <i class="las la-file-excel"></i> @lang('Export Excel')
                    </a>
                    <a href="{{ route('user.wa_web.number_checker.index') }}" class="btn btn--outline-base">
                        <i class="las la-undo"></i> @lang('Back')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @if ($check->error_message)
                <div class="alert alert-danger mb-3" id="scanErrorAlert">
                    <i class="las la-exclamation-triangle"></i> {{ __($check->error_message) }}
                </div>
            @endif

            <div class="row gy-3 mb-4">
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Total Numbers')</span>
                            <h3 class="mt-2 mb-0" id="statTotal">{{ $check->total_count }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Checked')</span>
                            <h3 class="mt-2 mb-0"><span id="statChecked">{{ $check->checked_count }}</span> (<span id="statPercent">{{ $percent }}</span>%)</h3>
                        </div>
                    </div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Active on WhatsApp')</span>
                            <h3 class="mt-2 mb-0 text--success" id="statValid">{{ $check->valid_count }}</h3>
                        </div>
                    </div>
                </div>
                <div class="col-xxl-3 col-sm-6">
                    <div class="card custom--card">
                        <div class="card-body">
                            <span class="text-muted fs-14">@lang('Not on WhatsApp')</span>
                            <h3 class="mt-2 mb-0 text--danger" id="statInvalid">{{ $check->invalid_count }}</h3>
                        </div>
                    </div>
                </div>
            </div>

            <div class="progress mb-4" style="height: 8px;">
                <div id="scanProgressBar" class="progress-bar bg-success" role="progressbar" style="width: {{ $percent }}%;" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"></div>
            </div>

            <div class="btn--group mb-3">
                <a href="{{ route('user.wa_web.number_checker.show', ['id' => $check->id, 'filter' => 'all']) }}" class="btn btn-sm {{ $filter === 'all' ? 'btn--base' : 'btn--dark' }}">@lang('All') ({{ $check->total_count }})</a>
                <a href="{{ route('user.wa_web.number_checker.show', ['id' => $check->id, 'filter' => 'valid']) }}" class="btn btn-sm {{ $filter === 'valid' ? 'btn--base' : 'btn--dark' }}">@lang('Active') ({{ $check->valid_count }})</a>
                <a href="{{ route('user.wa_web.number_checker.show', ['id' => $check->id, 'filter' => 'invalid']) }}" class="btn btn-sm {{ $filter === 'invalid' ? 'btn--base' : 'btn--dark' }}">@lang('Not Registered') ({{ $check->invalid_count }})</a>
                <a href="{{ route('user.wa_web.number_checker.show', ['id' => $check->id, 'filter' => 'pending']) }}" class="btn btn-sm {{ $filter === 'pending' ? 'btn--base' : 'btn--dark' }}">@lang('Pending') ({{ max(0, $check->total_count - $check->checked_count) }})</a>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Name')</th>
                            <th>@lang('Phone')</th>
                            <th>@lang('WhatsApp Status')</th>
                            <th>@lang('JID')</th>
                            <th>@lang('Checked At')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td>{{ __($item->name ?: $item->phone) }}</td>
                                <td><code>{{ $item->phone }}</code></td>
                                <td>
                                    @if ($item->status === 'valid')
                                        <span class="badge badge--success">@lang('Active on WhatsApp')</span>
                                    @elseif ($item->status === 'invalid')
                                        <span class="badge badge--danger">@lang('Not on WhatsApp')</span>
                                    @elseif ($item->status === 'failed')
                                        <span class="badge badge--danger">@lang('Failed')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Pending')</span>
                                    @endif
                                </td>
                                <td><code>{{ $item->jid ?? '-' }}</code></td>
                                <td>{{ $item->checked_at ? showDateTime($item->checked_at) : '-' }}</td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($items->hasPages())
                    <div class="mt-3">{{ paginateLinks($items->appends(['filter' => $filter])) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="saveToGroupModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">@lang('Save Verified Numbers to Group')</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="{{ route('user.wa_web.number_checker.save_group', $check->id) }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <p class="text-muted mb-3">
                            @lang('Save all') <strong>{{ $check->valid_count }}</strong> @lang('active WhatsApp numbers to your Web Audience and assign them to a group.')
                        </p>
                        <div class="form-group">
                            <label class="label-two">@lang('Existing Group')</label>
                            <select name="wa_web_group_id" class="form--control form-two">
                                <option value="">@lang('Choose existing group...')</option>
                                @foreach ($groups as $g)
                                    <option value="{{ $g->id }}">{{ __($g->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Or Create New Group')</label>
                            <input type="text" name="new_group_name" class="form--control form-two" placeholder="@lang('e.g. Verified Leads')">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Active Contacts')</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";

            let running = false;
            const processUrl = "{{ route('user.wa_web.number_checker.process', $check->id) }}";
            const csrfToken = "{{ csrf_token() }}";

            function stepBatch(autoContinue) {
                if (running) return;
                running = true;
                const $btn = $('#runBatchBtn');
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + "@lang('Scanning...')");

                $.post(processUrl, { _token: csrfToken })
                    .done(function(res) {
                        const data = res.data || {};
                        const total = Number(data.total_count || 0);
                        const checked = Number(data.checked_count || 0);
                        const pct = total > 0 ? Math.round((checked / total) * 100) : 0;

                        $('#statTotal').text(total);
                        $('#statChecked').text(checked);
                        $('#statPercent').text(pct);
                        $('#statValid').text(data.valid_count ?? 0);
                        $('#statInvalid').text(data.invalid_count ?? 0);
                        $('#scanProgressBar').css('width', pct + '%').attr('aria-valuenow', pct);

                        if (data.status === 'failed') {
                            notify('error', data.error_message || res.message?.[0] || "@lang('Scan failed.')");
                            running = false;
                            $btn.prop('disabled', false).html('<i class="las la-redo"></i> ' + "@lang('Retry Scan')");
                            return;
                        }

                        if (Number(data.remaining_count || 0) > 0 && autoContinue) {
                            running = false;
                            setTimeout(function() { stepBatch(true); }, 350);
                        } else {
                            window.location.reload();
                        }
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || "@lang('Failed to process batch.')");
                        running = false;
                        $btn.prop('disabled', false).html('<i class="las la-play"></i> ' + "@lang('Scan Next Batch')");
                    });
            }

            $('#runBatchBtn').on('click', function() {
                stepBatch(true);
            });

            @if ($hasPending)
                stepBatch(true);
            @endif
        })(jQuery);
    </script>
@endpush
