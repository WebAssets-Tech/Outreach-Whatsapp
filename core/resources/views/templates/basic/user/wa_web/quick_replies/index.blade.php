@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Canned responses and linked templates scoped per device for the WhatsApp Web Inbox.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" id="openNewQuickReplyBtn">
                    <i class="las la-plus"></i> @lang('New Quick Reply')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.quick_replies.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="label-two fs-12 mb-1">@lang('Search')</label>
                            <input type="text" name="search" value="{{ $search }}" class="form--control form-two" placeholder="@lang('Search title or message...')">
                        </div>
                        <div class="col-md-4">
                            <label class="label-two fs-12 mb-1">@lang('Device Scope')</label>
                            <select name="device_id" class="form--control form-two">
                                <option value="">@lang('All Devices')</option>
                                @foreach ($devices as $dev)
                                    <option value="{{ $dev->id }}" @selected($deviceId == $dev->id)>{{ __($dev->title) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if ($search || $deviceId)
                                <a href="{{ route('user.wa_web.quick_replies.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Device Scope')</th>
                            <th>@lang('Type')</th>
                            <th>@lang('Message')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($quickReplies as $qr)
                            <tr>
                                <td><strong>{{ __($qr->title) }}</strong></td>
                                <td>{{ __($qr->device->title ?? __('All Devices')) }}</td>
                                <td><span class="badge badge--info text-uppercase">{{ $qr->type ?: 'text' }}</span></td>
                                <td>{{ strLimit($qr->message, 80) }}</td>
                                <td>
                                    <div class="btn--group">
                                        <button type="button" class="btn btn--base btn-sm editQuickReplyBtn"
                                            data-action="{{ route('user.wa_web.quick_replies.update', $qr->id) }}"
                                            data-title="{{ $qr->title }}"
                                            data-device-id="{{ $qr->wa_device_id ?? '' }}"
                                            data-type="{{ $qr->type ?: 'text' }}"
                                            data-template-id="{{ $qr->meta['template_id'] ?? '' }}"
                                            data-message="{{ $qr->message }}">
                                            <i class="las la-edit"></i> @lang('Edit')
                                        </button>
                                        <form action="{{ route('user.wa_web.quick_replies.destroy', $qr->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this quick reply?')');">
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
                @if ($quickReplies->hasPages())
                    <div class="mt-3">{{ paginateLinks($quickReplies) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="quickReplyModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="qrModalTitle">@lang('Add Quick Reply')</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="qrModalForm" action="{{ route('user.wa_web.quick_replies.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Title')*</label>
                            <input type="text" name="title" id="qrTitleInput" class="form--control form-two" required>
                        </div>
                        <div class="row gy-2">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="label-two">@lang('Device Scope')</label>
                                    <select name="wa_device_id" id="qrDeviceSelect" class="form--control form-two">
                                        <option value="">@lang('All Devices')</option>
                                        @foreach ($devices as $dev)
                                            <option value="{{ $dev->id }}">{{ __($dev->title) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="label-two">@lang('Source Type')</label>
                                    <select name="type" id="qrTypeSelect" class="form--control form-two">
                                        <option value="text">@lang('Custom Text')</option>
                                        <option value="template">@lang('Saved Template')</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="form-group d-none" id="qrTemplateWrap">
                            <label class="label-two">@lang('Template')*</label>
                            <select name="template_id" id="qrTemplateSelect" class="form--control form-two">
                                <option value="">@lang('-- Choose Template --')</option>
                                @foreach ($templates as $tpl)
                                    <option value="{{ $tpl->id }}">{{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group" id="qrMessageWrap">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="label-two mb-0">@lang('Message')*</label>
                                <div class="d-flex gap-1">
                                    <button type="button" class="btn btn-sm btn--outline-base py-0 px-2 qr-chip" data-chip="@{{name}}">@{{name}}</button>
                                    <button type="button" class="btn btn-sm btn--outline-base py-0 px-2 qr-chip" data-chip="@{{phone}}">@{{phone}}</button>
                                </div>
                            </div>
                            <textarea name="message" id="qrMessageInput" rows="4" class="form--control form-two"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Quick Reply')</button>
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
            const storeUrl = @json(route('user.wa_web.quick_replies.store'));
            const modalEl = document.getElementById('quickReplyModal');
            const $qrForm = $('#qrModalForm');

            function syncQrType() {
                const isTpl = $qrForm.find('[name="type"]').val() === 'template';
                $('#qrTemplateWrap').toggleClass('d-none', !isTpl);
                $('#qrMessageWrap').toggleClass('d-none', isTpl);
                $qrForm.find('[name="message"]').prop('required', !isTpl);
                $qrForm.find('[name="template_id"]').prop('required', isTpl);
            }

            $qrForm.find('[name="type"]').on('change', syncQrType);

            $('.qr-chip').on('click', function() {
                const ta = $qrForm.find('[name="message"]')[0];
                if (!ta) return;
                ta.value += (ta.value ? ' ' : '') + $(this).data('chip');
                ta.focus();
            });

            $('#openNewQuickReplyBtn').on('click', function() {
                $('#qrModalTitle').text('Add Quick Reply');
                $qrForm.attr('action', storeUrl);
                $qrForm.find('[name="title"]').val('');
                $qrForm.find('[name="wa_device_id"]').val('');
                $qrForm.find('[name="type"]').val('text');
                $qrForm.find('[name="template_id"]').val('');
                $qrForm.find('[name="message"]').val('');
                syncQrType();
                new bootstrap.Modal(modalEl).show();
            });

            $('.editQuickReplyBtn').on('click', function() {
                const btn = $(this);
                $('#qrModalTitle').text('Edit Quick Reply');
                $qrForm.attr('action', btn.data('action'));
                $qrForm.find('[name="title"]').val(btn.data('title'));
                $qrForm.find('[name="wa_device_id"]').val(btn.data('device-id') || '');
                $qrForm.find('[name="type"]').val(btn.data('type') || 'text');
                $qrForm.find('[name="template_id"]').val(btn.data('template-id') || '');
                $qrForm.find('[name="message"]').val(btn.data('message') || '');
                syncQrType();
                new bootstrap.Modal(modalEl).show();
            });
        })(jQuery);
    </script>
@endpush
