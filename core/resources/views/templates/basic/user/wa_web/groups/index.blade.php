@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Organize Web Audience into groups, sync WhatsApp groups from a connected device, or export group participants in one click.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <button type="button" class="btn btn--dark" data-bs-toggle="modal" data-bs-target="#scrapeGroupModal">
                        <i class="las la-file-export"></i> @lang('Scrape & Export from Device')
                    </button>
                    <button type="button" class="btn btn--info btn-shadow" data-bs-toggle="modal" data-bs-target="#syncGroupModal">
                        <i class="las la-sync"></i> @lang('Sync WhatsApp Groups')
                    </button>
                    <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#addGroupModal">
                        <i class="las la-plus"></i> @lang('New Group')
                    </button>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.groups.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-10">
                            <input type="text" name="search" value="{{ $search ?? '' }}" class="form--control form-two" placeholder="@lang('Search group name...')">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Search')</button>
                            @if (!empty($search))
                                <a href="{{ route('user.wa_web.groups.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Name')</th>
                            <th>@lang('Contacts')</th>
                            <th>@lang('Description')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($groups as $g)
                            <tr>
                                <td>{{ __($g->name) }}</td>
                                <td><span class="badge badge--primary">{{ $g->customers_count }}</span></td>
                                <td>{{ __($g->description ?? '-') }}</td>
                                <td>
                                    <div class="btn--group">
                                        @if ($g->customers_count > 0)
                                            <button type="button" class="btn btn--info btn-sm viewParticipantsBtn"
                                                data-url="{{ route('user.wa_web.groups.participants', $g->id) }}"
                                                data-csv="{{ route('user.wa_web.groups.export', ['id' => $g->id, 'format' => 'csv']) }}"
                                                data-xlsx="{{ route('user.wa_web.groups.export', ['id' => $g->id, 'format' => 'xlsx']) }}">
                                                <i class="las la-users"></i> @lang('Participants')
                                            </button>
                                            <a href="{{ route('user.wa_web.groups.export', ['id' => $g->id, 'format' => 'csv']) }}" class="btn btn--dark btn-sm">
                                                <i class="las la-file-csv"></i> @lang('CSV')
                                            </a>
                                            <a href="{{ route('user.wa_web.groups.export', ['id' => $g->id, 'format' => 'xlsx']) }}" class="btn btn--outline-base btn-sm">
                                                <i class="las la-file-excel"></i> @lang('Excel')
                                            </a>
                                        @endif
                                        <button type="button" class="btn btn--base btn-sm editGroupBtn"
                                            data-action="{{ route('user.wa_web.groups.update', $g->id) }}"
                                            data-name="{{ $g->name }}"
                                            data-description="{{ $g->description }}">
                                            <i class="las la-edit"></i> @lang('Edit')
                                        </button>
                                        <form action="{{ route('user.wa_web.groups.destroy', $g->id) }}" method="POST" class="d-inline no-submit-loader" onsubmit="return confirm('@lang('Delete this group?')')">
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
                @if ($groups->hasPages())
                    <div class="mt-3">{{ paginateLinks($groups) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="addGroupModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Create Group')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.groups.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Group Name')</label><input type="text" name="name" class="form--control form-two" required></div>
                        <div class="form-group"><label class="label-two">@lang('Description')</label><input type="text" name="description" class="form--control form-two"></div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save')</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="editGroupModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Edit Group')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form id="editGroupForm" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Group Name')*</label><input type="text" name="name" id="editGroupName" class="form--control form-two" required></div>
                        <div class="form-group mb-0"><label class="label-two">@lang('Description')</label><input type="text" name="description" id="editGroupDesc" class="form--control form-two"></div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Update Group')</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="syncGroupModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Sync Groups from Connected Device')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.groups.sync_device') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Connected Device')</label>
                            <select name="wa_device_id" class="form--control form-two" required>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option> @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Sync Now')</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="scrapeGroupModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">@lang('Scrape & Export Live WhatsApp Group')</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="scrapeGroupForm" action="{{ route('user.wa_web.groups.scrape_export') }}" method="POST" class="no-submit-loader">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Connected Device')</label>
                            <div class="input-group">
                                <select name="wa_device_id" id="scrapeDeviceSelect" class="form--control form-two" required>
                                    @forelse ($devices as $dev)
                                        <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option>
                                    @empty
                                        <option value="">@lang('No connected device')</option>
                                    @endforelse
                                </select>
                                <button type="button" id="loadDeviceGroupsBtn" class="btn btn--info" @disabled($devices->isEmpty())>
                                    <i class="las la-sync"></i> @lang('Fetch')
                                </button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('WhatsApp Group')</label>
                            <select name="group_jid" id="scrapeGroupSelect" class="form--control form-two" required>
                                <option value="">@lang('Click Fetch to load groups from device...')</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Export Format')</label>
                            <select name="format" class="form--control form-two">
                                <option value="csv">@lang('CSV (.csv)')</option>
                                <option value="xlsx">@lang('Excel (.xlsx)')</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn--base btn-shadow w-100" @disabled($devices->isEmpty())>
                            <i class="las la-download"></i> @lang('Extract & Download Participants')
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="participantsModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="participantsModalTitle">@lang('Group Participants')</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex justify-content-end gap-2 mb-3">
                        <a href="#" id="modalExportCsvBtn" class="btn btn--dark btn-sm"><i class="las la-file-csv"></i> @lang('Export CSV')</a>
                        <a href="#" id="modalExportXlsxBtn" class="btn btn--base btn-sm"><i class="las la-file-excel"></i> @lang('Export Excel')</a>
                    </div>
                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                        <table class="table table--responsive--sm">
                            <thead>
                                <tr>
                                    <th>@lang('Name')</th>
                                    <th>@lang('Phone')</th>
                                    <th>@lang('Source')</th>
                                </tr>
                            </thead>
                            <tbody id="participantsTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";

            $('.viewParticipantsBtn').on('click', function() {
                const url = $(this).data('url');
                $('#modalExportCsvBtn').attr('href', $(this).data('csv'));
                $('#modalExportXlsxBtn').attr('href', $(this).data('xlsx'));
                $('#participantsTableBody').html('<tr><td colspan="3" class="text-center">@lang("Loading...")</td></tr>');
                $('#participantsModal').modal('show');

                $.get(url).done(function(res) {
                    if (res.status === 'error') {
                        $('#participantsTableBody').html('<tr><td colspan="3" class="text-center text-danger">@lang("Failed to load participants.")</td></tr>');
                        return;
                    }
                    const groupName = res.data?.group?.name || "@lang('Group Participants')";
                    const list = res.data?.participants || [];
                    $('#participantsModalTitle').text(groupName + ' (' + list.length + ')');

                    if (!list.length) {
                        $('#participantsTableBody').html('<tr><td colspan="3" class="text-center">@lang("No participants found.")</td></tr>');
                        return;
                    }

                    const rowsHtml = list.map(function(p) {
                        const name = $('<div>').text(p.name || p.phone).html();
                        const phone = $('<div>').text(p.phone || '').html();
                        const source = $('<div>').text(p.source || '').html();
                        return '<tr><td>' + name + '</td><td><code>' + phone + '</code></td><td><span class="badge badge--info">' + source + '</span></td></tr>';
                    }).join('');
                    $('#participantsTableBody').html(rowsHtml);
                }).fail(function() {
                    $('#participantsTableBody').html('<tr><td colspan="3" class="text-center text-danger">@lang("Failed to load participants.")</td></tr>');
                });
            });

            const $scrapeForm = $('#scrapeGroupForm');
            $('#loadDeviceGroupsBtn').on('click', function() {
                const deviceId = $scrapeForm.find('[name="wa_device_id"]').val();
                if (!deviceId) return;

                const $btn = $(this);
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i>');

                $.get("{{ route('user.wa_web.groups.device_groups') }}", { wa_device_id: deviceId })
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || "@lang('Could not fetch groups.')");
                            return;
                        }
                        const groups = res.data?.groups || [];
                        const $sel = $scrapeForm.find('[name="group_jid"]').empty();
                        if (!groups.length) {
                            $sel.append('<option value="">@lang("No groups found on this device")</option>');
                            return;
                        }
                        groups.forEach(function(g) {
                            const label = $('<div>').text(g.subject + ' (' + g.participants_count + ' members)').html();
                            const jid = $('<div>').text(g.jid).html();
                            $sel.append('<option value="' + jid + '">' + label + '</option>');
                        });
                        notify('success', groups.length + ' @lang("groups loaded from device.")');
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || "@lang('Failed to fetch device groups.')");
                    })
                    .always(function() {
                        $btn.prop('disabled', false).html(orig);
                    });
            });
            $('.editGroupBtn').on('click', function() {
                const $editGroupForm = $('#editGroupForm');
                $editGroupForm.attr('action', $(this).data('action'));
                $editGroupForm.find('[name="name"]').val($(this).data('name'));
                $editGroupForm.find('[name="description"]').val($(this).data('description') || '');
                new bootstrap.Modal(document.getElementById('editGroupModal')).show();
            });
        })(jQuery);
    </script>
@endpush
