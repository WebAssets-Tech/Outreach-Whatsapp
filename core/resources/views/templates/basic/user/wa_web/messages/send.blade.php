@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Send any text, media, document, location, or poll immediately via WhatsApp Web with live preview.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.bulk_send.create') }}" class="btn btn--info btn-shadow">
                    <i class="las la-rocket"></i> @lang('Switch to Bulk Send')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <form id="waSingleSendForm" action="{{ route('user.wa_web.send_message.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row gy-4">
                    <div class="col-lg-7">
                        <div class="card custom--card">
                            <div class="card-body">
                                <div class="row gy-3 mb-3">
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Connected Device')*</label>
                                            <select name="wa_device_id" class="form--control form-two" required>
                                                @forelse ($devices as $device)
                                                    <option value="{{ $device->id }}">{{ __($device->title) }} ({{ $device->phone_number }})</option>
                                                @empty
                                                    <option value="">@lang('No connected device found')</option>
                                                @endforelse
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Pick from Web Audience (Optional)')</label>
                                            <select id="customerPicker" data-wa-el="customer-picker" class="form--control form-two select2">
                                                <option value="">@lang('Select a contact...')</option>
                                                @foreach ($customers as $c)
                                                    <option value="{{ $c->phone }}" data-name="{{ $c->name }}">{{ __($c->name) }} ({{ $c->phone }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Recipient Phone (with country code)')*</label>
                                            <input type="text" name="phone" id="recipientPhoneInput" class="form--control form-two"
                                                value="{{ old('phone') }}" placeholder="e.g. 923001234567" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Recipient Name (for @{{name}} shortcode)')</label>
                                            <input type="text" name="recipient_name" id="recipientNameInput" class="form--control form-two"
                                                value="{{ old('recipient_name') }}" placeholder="e.g. Ahmed">
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="form-group mb-0">
                                            <label class="label-two">@lang('Load Local Template (Optional)')</label>
                                            <select name="template_id" id="singleTemplatePicker" class="form--control form-two">
                                                <option value="">@lang('-- Compose Custom Message --')</option>
                                                @foreach ($templates as $tpl)
                                                    <option value="{{ $tpl->id }}" @selected(old('template_id', $preselectedTemplateId) == $tpl->id)>
                                                        {{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                @include('Template::user.wa_web.partials.rich_composer', [
                                    'composerId'   => 'waSingleSendComposer',
                                    'previewId'    => 'waSingleSendPreview',
                                    'selectedType' => old('type', 'text'),
                                    'metaValues'   => old('meta', []),
                                ])

                                <div class="border rounded p-3 mt-3">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="saveAsTemplateChk" name="save_as_template" value="1">
                                        <label class="form-check-label fw-semibold" for="saveAsTemplateChk">
                                            @lang('Save this message as a Local Template for reuse')
                                        </label>
                                    </div>
                                    <div class="form-group mt-2 mb-0 d-none" id="saveAsTemplateTitleBox">
                                        <input type="text" name="template_title" class="form--control form-two" placeholder="@lang('Template Title (e.g. Promo Reply)')">
                                    </div>
                                </div>

                                <div class="mt-4">
                                    <button type="submit" class="btn btn--base btn-shadow w-100">
                                        <i class="lab la-telegram"></i> @lang('Send Instant Message')
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="sticky-top" style="top: 85px; z-index: 1;">
                            @include('Template::user.wa_web.partials.phone_preview', [
                                'previewId'   => 'waSingleSendPreview',
                                'initialType' => 'text',
                                'initialMeta' => [],
                            ])
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const $form = $('#waSingleSendForm');
            const templatesMap = @json($templatesJson);

            $form.find('[data-wa-el="customer-picker"]').on('change', function() {
                const opt = $(this).find('option:selected');
                if ($(this).val()) {
                    $form.find('[name="phone"]').val($(this).val());
                    if (opt.data('name')) $form.find('[name="recipient_name"]').val(opt.data('name'));
                }
            });

            function applySelectedTemplate() {
                const tplId = $form.find('[name="template_id"]').val();
                if (tplId && templatesMap[tplId] && window.WaWebRichComposer?.instances?.waSingleSendComposer) {
                    window.WaWebRichComposer.instances.waSingleSendComposer.setTemplate(templatesMap[tplId]);
                }
            }

            $form.find('[name="template_id"]').on('change', applySelectedTemplate);

            $form.find('[name="save_as_template"]').on('change', function() {
                $('#saveAsTemplateTitleBox').toggleClass('d-none', !this.checked);
            });

            $(function() {
                setTimeout(applySelectedTemplate, 50);
            });
        })(jQuery);
    </script>
@endpush
