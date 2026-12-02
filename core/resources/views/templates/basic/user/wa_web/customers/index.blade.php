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
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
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
                                <td>{{ __($c->name) }}</td>
                                <td>{{ $c->phone }}</td>
                                <td><span class="badge badge--info">{{ strtoupper($c->source) }}</span></td>
                                <td>{{ $c->groups->pluck('name')->implode(', ') ?: '-' }}</td>
                                <td>
                                    <form action="{{ route('user.wa_web.customers.destroy', $c->id) }}" method="POST" class="d-inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                    </form>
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
@endsection
