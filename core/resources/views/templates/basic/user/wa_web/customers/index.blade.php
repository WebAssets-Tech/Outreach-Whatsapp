@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Remaining Web Contact Limit:') <strong>{{ printLimit($user->wa_web_contact_limit) }}</strong></p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <button type="button" class="btn btn--info btn-shadow" data-bs-toggle="modal" data-bs-target="#importCsvModal">
                        <i class="las la-file-csv"></i> @lang('Import CSV')
                    </button>
                    <button type="button" class="btn btn--dark" data-bs-toggle="modal" data-bs-target="#importDeviceModal">
                        <i class="las la-mobile"></i> @lang('Import from Device')
                    </button>
                    <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
                        <i class="las la-plus"></i> @lang('Add Contact')
                    </button>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            {{-- Filter & Bulk Actions Bar --}}
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.customers.index') }}" class="row g-2 align-items-end mb-3">
                        <div class="col-md-5">
                            <label class="label-two fs-12 mb-1">@lang('Search Name or Phone')</label>
                            <input type="text" name="search" value="{{ $search ?? '' }}" class="form--control form-two" placeholder="@lang('Search contact...')">
                        </div>
                        <div class="col-md-5">
                            <label class="label-two fs-12 mb-1">@lang('Filter by Group')</label>
                            <select name="group_id" class="form--control form-two">
                                <option value="">@lang('All Groups')</option>
                                @foreach ($groups as $g)
                                    <option value="{{ $g->id }}" @selected(($groupId ?? '') == $g->id)>{{ __($g->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if (!empty($search) || !empty($groupId))
                                <a href="{{ route('user.wa_web.customers.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>

                    <form id="bulkCustomersForm" action="{{ route('user.wa_web.customers.bulk_action') }}" method="POST" class="d-flex flex-wrap align-items-center gap-2 border-top pt-3">
                        @csrf
                        <input type="hidden" name="action" id="bulkActionInput" value="">
                        <select name="wa_web_group_id" id="bulkGroupSelect" class="form--control form-two" style="max-width: 240px;">
                            <option value="">@lang('Assign selected to group...')</option>
                            @foreach ($groups as $g)
                                <option value="{{ $g->id }}">{{ __($g->name) }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn--info btn-sm" id="btnBulkAssign">
                            <i class="las la-folder-plus"></i> @lang('Assign Selected')
                        </button>
                        <button type="button" class="btn btn--danger btn-sm" id="btnBulkDelete">
                            <i class="las la-trash"></i> @lang('Delete Selected')
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm ms-auto" id="btnDeleteAllCustomers">
                            <i class="las la-exclamation-triangle"></i> @lang('Delete All')
                        </button>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th style="width: 38px;"><input type="checkbox" id="chkAllCustomers" data-wa-el="chk-all-customers"></th>
                            <th>@lang('Name')</th>
                            <th>@lang('Phone')</th>
                            <th>@lang('Source')</th>
                            <th>@lang('Groups')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $c)
                            <tr>
                                <td><input type="checkbox" class="customerRowChk" name="customer_ids[]" form="bulkCustomersForm" value="{{ $c->id }}"></td>
                                <td>{{ __($c->name) }}</td>
                                <td>{{ $c->phone }}</td>
                                <td><span class="badge badge--info">{{ strtoupper($c->source) }}</span></td>
                                <td>{{ $c->groups->pluck('name')->implode(', ') ?: '-' }}</td>
                                <td>
                                    <div class="btn--group">
                                        <button type="button" class="btn btn--base btn-sm editCustomerBtn"
                                            data-action="{{ route('user.wa_web.customers.update', $c->id) }}"
                                            data-name="{{ $c->name }}"
                                            data-phone="{{ $c->phone }}"
                                            data-groups='@json($c->groups->pluck("id")->values())'>
                                            <i class="las la-edit"></i> @lang('Edit')
                                        </button>
                                        <form action="{{ route('user.wa_web.customers.destroy', $c->id) }}" method="POST" class="d-inline">
                                            @csrf @method('DELETE')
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
                @if ($customers->hasPages())
                    <div class="mt-3">{{ paginateLinks($customers) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="addCustomerModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Add Contact')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.customers.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Name')</label><input type="text" name="name" class="form--control form-two"></div>
                        <div class="form-group"><label class="label-two">@lang('Phone (with country code)')</label><input type="text" name="phone" class="form--control form-two" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Group (Optional)')</label>
                            <select name="group_id" class="form--control form-two">
                                <option value="">@lang('None')</option>
                                @foreach ($groups as $g) <option value="{{ $g->id }}">{{ __($g->name) }}</option> @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save')</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="importCsvModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('Import Contacts (CSV / Excel)')</h5>
                        <p class="modal-subtitle">@lang('Upload your .csv or .xlsx contact sheet matching the sample format below.')</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="{{ route('user.wa_web.customers.import_csv') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body">
                        <div class="csv-form-wrapper">
                            <div class="csv-form-wrapper__left">
                                <div class="form-group">
                                    <label class="label-two">@lang('Upload File (.csv, .txt, .xlsx, .xls)')*</label>
                                    <input type="file" name="file" class="form--control form-two" accept=".csv,.txt,.xlsx,.xls" required>
                                    <small class="text-muted">@lang('Maximum file size 5MB. Column 1 = name, Column 2 = phone with country code.')</small>
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Assign Group (Optional)')</label>
                                    <select name="group_id" class="form--control form-two">
                                        <option value="">@lang('None')</option>
                                        @foreach ($groups as $g)
                                            <option value="{{ $g->id }}">{{ __($g->name) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn btn--base btn-shadow w-100 mt-2">
                                    <i class="las la-upload"></i> @lang('Import Contacts')
                                </button>
                            </div>

                            <div class="csv-form-wrapper__right">
                                <div class="instruction-wrapper">
                                    <p class="title">@lang('Sample File Format & Steps')</p>
                                    <ol class="instruction-list">
                                        <li class="instruction-list__item">@lang('Download the sample CSV file below to see the exact column layout.')</li>
                                        <li class="instruction-list__item">@lang('Column A (name): Contact full name (e.g. Zahid Nazir).')</li>
                                        <li class="instruction-list__item">@lang('Column B (phone): Mobile number including country code (e.g. 919876543210 or 923001234567).')</li>
                                        <li class="instruction-list__item">@lang('Save as .csv or .xlsx and upload the file on the left.')</li>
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
                                        <a href="{{ route('user.wa_web.customers.sample_csv') }}" class="btn--white btn btn--sm">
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

    <div class="modal custom--modal fade" id="importDeviceModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Import Contacts from Device Chats')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.customers.import_device') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Select Device')</label>
                            <select name="wa_device_id" class="form--control form-two" required>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option> @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Import Now')</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="editCustomerModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Edit Contact')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form id="editCustomerForm" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Name')</label><input type="text" name="name" id="editCustName" class="form--control form-two"></div>
                        <div class="form-group"><label class="label-two">@lang('Phone (with country code)')*</label><input type="text" name="phone" id="editCustPhone" class="form--control form-two" required></div>
                        <div class="form-group mb-0">
                            <label class="label-two">@lang('Groups')</label>
                            <select name="group_ids[]" id="editCustGroups" class="form--control form-two" multiple size="4">
                                @foreach ($groups as $g)
                                    <option value="{{ $g->id }}">{{ __($g->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Update Contact')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const $bulkForm = $('#bulkCustomersForm');
            const $editForm = $('#editCustomerForm');

            $('[data-wa-el="chk-all-customers"]').on('change', function() {
                $('.customerRowChk').prop('checked', this.checked);
            });
            $('.editCustomerBtn').on('click', function() {
                const btn = $(this);
                $editForm.attr('action', btn.data('action'));
                $editForm.find('[name="name"]').val(btn.data('name'));
                $editForm.find('[name="phone"]').val(btn.data('phone'));
                const grpIds = (btn.data('groups') || []).map(String);
                $editForm.find('[name="group_ids[]"] option').each(function() {
                    $(this).prop('selected', grpIds.includes(String(this.value)));
                });
                new bootstrap.Modal(document.getElementById('editCustomerModal')).show();
            });
            $('#btnBulkAssign').on('click', function() {
                if (!$bulkForm.find('[name="wa_web_group_id"]').val()) { notify('error', 'Choose a target group first.'); return; }
                $bulkForm.find('[name="action"]').val('bulk_assign_group');
                $bulkForm[0]?.submit();
            });
            $('#btnBulkDelete').on('click', function() {
                if (!confirm('Delete selected contacts?')) return;
                $bulkForm.find('[name="action"]').val('bulk_delete');
                $bulkForm[0]?.submit();
            });
            $('#btnDeleteAllCustomers').on('click', function() {
                if (!confirm('Delete ALL contacts from your Web Audience? This cannot be undone.')) return;
                $bulkForm.find('[name="action"]').val('delete_all');
                $bulkForm[0]?.submit();
            });
        })(jQuery);
    </script>
@endpush
