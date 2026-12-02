@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Validate single numbers or bulk CSV/Excel lists to find active WhatsApp accounts before broadcasting.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.number_checker.sample_csv') }}" class="btn btn--dark">
                        <i class="las la-download"></i> @lang('Sample CSV')
                    </a>
                    <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#bulkScanModal">
                        <i class="las la-search"></i> @lang('New Bulk Scan')
                    </button>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <h6 class="mb-3">@lang('Quick Single Number Check')</h6>
                    <form id="quickCheckForm" class="no-submit-loader row gy-3 align-items-end">
                        @csrf
                        <div class="col-md-4">
                            <label class="label-two">@lang('Connected Device')</label>
                            <select name="wa_device_id" id="quickDeviceId" class="form--control form-two" required>
                                @forelse ($devices as $dev)
                                    <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option>
                                @empty
                                    <option value="">@lang('No authenticated device connected')</option>
                                @endforelse
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="label-two">@lang('Phone Number (with country code)')</label>
                            <input type="text" name="phone" id="quickPhoneInput" class="form--control form-two" placeholder="923001234567" required>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" id="quickCheckBtn" class="btn btn--base btn-shadow w-100" @disabled($devices->isEmpty())>
                                <i class="las la-check-circle"></i> @lang('Check Number')
                            </button>
                        </div>
                    </form>
                    <div id="quickCheckResult" class="mt-3 d-none"></div>
                </div>
            </div>

            <div class="dashboard-table">
                <div class="dashboard-table__top">
                    <h5 class="dashboard-table__title mb-0">@lang('Bulk Validation Scans')</h5>
                </div>
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Source')</th>
                            <th>@lang('Progress')</th>
                            <th>@lang('Active / Invalid')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($checks as $check)
                            <tr>
                                <td>{{ __($check->title) }}</td>
                                <td>{{ __($check->device->title ?? '-') }}</td>
                                <td><span class="badge badge--info">{{ strtoupper($check->source) }}</span></td>
                                <td>{{ $check->checked_count }} / {{ $check->total_count }}</td>
                                <td>
                                    <span class="badge badge--success">{{ $check->valid_count }} @lang('Active')</span>
                                    <span class="badge badge--danger">{{ $check->invalid_count }} @lang('Inactive')</span>
                                </td>
                                <td>
                                    @if ($check->status === 'completed')
                                        <span class="badge badge--success">@lang('Completed')</span>
                                    @elseif ($check->status === 'failed')
                                        <span class="badge badge--danger">@lang('Failed')</span>
                                    @elseif ($check->status === 'processing')
                                        <span class="badge badge--info">@lang('Processing')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Pending')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.number_checker.show', $check->id) }}" class="btn btn--info btn-sm">
                                            <i class="las la-eye"></i> @lang('Report')
                                        </a>
                                        @if ($check->valid_count > 0)
                                            <a href="{{ route('user.wa_web.number_checker.export', ['id' => $check->id, 'filter' => 'valid', 'format' => 'csv']) }}" class="btn btn--dark btn-sm">
                                                <i class="las la-file-csv"></i> @lang('Export Valid')
                                            </a>
                                        @endif
                                        <form action="{{ route('user.wa_web.number_checker.destroy', $check->id) }}" method="POST" class="d-inline no-submit-loader" onsubmit="return confirm('@lang('Delete this number scan report?')')">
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
                @if ($checks->hasPages())
                    <div class="mt-3">{{ paginateLinks($checks) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="bulkScanModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('New Bulk Number Validation Scan')</h5>
                        <p class="modal-subtitle">@lang('Paste phone numbers, upload a CSV/Excel list, or pick an existing Web Group.')</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ route('user.wa_web.number_checker.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body">
                        <div class="csv-form-wrapper">
                            <div class="csv-form-wrapper__left">
                                <div class="form-group">
                                    <label class="label-two">@lang('Scan Title (Optional)')</label>
                                    <input type="text" name="title" class="form--control form-two" placeholder="@lang('e.g. Lead List Verification')">
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Connected Device')*</label>
                                    <select name="wa_device_id" class="form--control form-two" required>
                                        @forelse ($devices as $dev)
                                            <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option>
                                        @empty
                                            <option value="">@lang('No authenticated device connected')</option>
                                        @endforelse
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Upload List (.csv, .txt, .xlsx, .xls)')</label>
                                    <input type="file" name="file" class="form--control form-two" accept=".csv,.txt,.xlsx,.xls">
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Or Select Existing Web Group')</label>
                                    <select name="wa_web_group_id" class="form--control form-two">
                                        <option value="">@lang('None')</option>
                                        @foreach ($groups as $g)
                                            <option value="{{ $g->id }}">{{ __($g->name) }} ({{ $g->customers_count }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Or Paste Numbers (one per line or comma separated)')</label>
                                    <textarea name="numbers" rows="4" class="form--control form-two" placeholder="923001234567&#10;919876543210&#10;John Doe,971501234567"></textarea>
                                </div>
                                <button type="submit" class="btn btn--base btn-shadow w-100 mt-2" @disabled($devices->isEmpty())>
                                    <i class="las la-play"></i> @lang('Start Number Scan')
                                </button>
                            </div>

                            <div class="csv-form-wrapper__right">
                                <div class="instruction-wrapper">
                                    <p class="title">@lang('How Bulk Validation Works')</p>
                                    <ol class="instruction-list">
                                        <li class="instruction-list__item">@lang('Include full country code on all numbers (without + or leading zeros).')</li>
                                        <li class="instruction-list__item">@lang('CSV/Excel files support header columns (name, phone) or single-column lists.')</li>
                                        <li class="instruction-list__item">@lang('Duplicate numbers are automatically removed before scanning.')</li>
                                        <li class="instruction-list__item">@lang('After scanning, you can export active numbers or save them directly into a Web Group.')</li>
                                    </ol>

                                    <div class="wa-web-sample-preview">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th><span class="wa-web-sample-col-badge">A</span>name</th>
                                                    <th><span class="wa-web-sample-col-badge">B</span>phone</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Zahid Nazir</td>
                                                    <td>919876543210</td>
                                                </tr>
                                                <tr>
                                                    <td>Maruf Ahmed</td>
                                                    <td>923001234567</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="download-btn">
                                        <a href="{{ route('user.wa_web.number_checker.sample_csv') }}" class="btn--white btn btn--sm">
                                            <i class="las la-download"></i> @lang('Download Sample CSV')
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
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

            $('#quickCheckForm').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#quickCheckBtn');
                const $box = $('#quickCheckResult');
                const orig = $btn.html();

                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + "@lang('Checking...')");
                $box.addClass('d-none').empty();

                $.post("{{ route('user.wa_web.number_checker.quick_check') }}", $(this).serialize())
                    .done(function(res) {
                        if (res.status === 'error') {
                            const msg = res.message?.[0] || "@lang('Unable to check number.')";
                            $box.removeClass('d-none').html('<div class="alert alert-danger mb-0">' + $('<div>').text(msg).html() + '</div>');
                            return;
                        }

                        const data = res.data || {};
                        const phone = $('<div>').text(data.phone || '').html();
                        if (data.exists) {
                            const jid = $('<div>').text(data.jid || '').html();
                            $box.removeClass('d-none').html(
                                '<div class="alert alert-success mb-0"><i class="las la-check-circle"></i> <strong>' + phone +
                                '</strong> @lang("is registered and active on WhatsApp")' + (jid ? ' (<code>' + jid + '</code>)' : '') + '.</div>'
                            );
                        } else {
                            $box.removeClass('d-none').html(
                                '<div class="alert alert-warning mb-0"><i class="las la-times-circle"></i> <strong>' + phone +
                                '</strong> @lang("is NOT registered on WhatsApp.")</div>'
                            );
                        }
                    })
                    .fail(function(xhr) {
                        const msg = xhr.responseJSON?.message?.[0] || "@lang('Failed to reach server.')";
                        $box.removeClass('d-none').html('<div class="alert alert-danger mb-0">' + $('<div>').text(msg).html() + '</div>');
                    })
                    .always(function() {
                        $btn.prop('disabled', false).html(orig);
                    });
            });
        })(jQuery);
    </script>
@endpush
