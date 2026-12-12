@php
    $isEdit    = $campaign->exists;
    $actionUrl = $isEdit ? route('user.wa_web.campaigns.update', $campaign->id) : route('user.wa_web.campaigns.store');
    $campTz    = old('timezone', $campaign->timezone ?: config('app.timezone'));
    $scheduledValue = old('scheduled_at');
    if (!$scheduledValue && $campaign->scheduled_at) {
        $scheduledValue = $campaign->scheduled_at->copy()->setTimezone($campTz)->format('Y-m-d\TH:i');
    } elseif (!$scheduledValue) {
        $scheduledValue = now($campTz)->addMinutes(5)->format('Y-m-d\TH:i');
    }
    $campMeta = $campaign->meta ?? [
        'body'       => $campaign->body,
        'caption'    => $campaign->body,
        'media_path' => $campaign->media_path,
    ];
@endphp

<form id="waCampaignForm" action="{{ $actionUrl }}" method="POST" enctype="multipart/form-data">
    @csrf
    <div class="row gy-4">
        <div class="col-lg-7">
            <div class="card custom--card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="las la-calendar-alt text--base me-1"></i> @lang('Schedule & Delivery Settings')</h6>
                </div>
                <div class="card-body">
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Campaign Title')*</label>
                                <input type="text" name="title" class="form--control form-two"
                                    value="{{ old('title', $campaign->title) }}" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Connected Device')*</label>
                                <select name="wa_device_id" class="form--control form-two" required>
                                    @foreach ($devices as $dev)
                                        <option value="{{ $dev->id }}" @selected(old('wa_device_id', $campaign->wa_device_id) == $dev->id)>
                                            {{ __($dev->title) }} ({{ $dev->phone_number }}) — {{ strtoupper($dev->status) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Scheduled Date & Time')*</label>
                                <input type="datetime-local" name="scheduled_at" class="form--control form-two" value="{{ $scheduledValue }}" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Timezone')</label>
                                <select name="timezone" class="form--control form-two select2">
                                    @foreach ($timezones as $tz)
                                        <option value="{{ $tz }}" @selected($campTz === $tz)>{{ $tz }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Min Delay (s)')</label>
                                <input type="number" name="delay_min_sec" class="form--control form-two"
                                    value="{{ old('delay_min_sec', $campaign->delay_min_sec ?: 3) }}" min="1" max="60" required>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Max Delay (s)')</label>
                                <input type="number" name="delay_max_sec" class="form--control form-two"
                                    value="{{ old('delay_max_sec', $campaign->delay_max_sec ?: 8) }}" min="1" max="120" required>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card custom--card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="las la-users text--base me-1"></i> {{ $isEdit ? __('Append New Recipients (Optional)') : __('Target Recipients') }}</h6>
                </div>
                <div class="card-body">
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Target Web Group (Optional)')</label>
                                <select name="wa_web_group_id" class="form--control form-two">
                                    <option value="">@lang('Select group...')</option>
                                    @foreach ($groups as $g)
                                        <option value="{{ $g->id }}" @selected(old('wa_web_group_id', $isEdit ? '' : $campaign->wa_web_group_id) == $g->id)>
                                            {{ __($g->name) }} ({{ $g->customers_count }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Upload CSV / Excel Contacts')</label>
                                <input type="file" name="contact_file" accept=".csv,.txt,.xls,.xlsx" class="form--control form-two">
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Manual Phone Numbers / Name,Phone (Optional)')</label>
                                <textarea name="numbers" rows="2" class="form--control form-two" placeholder="923001234567, 923011234567">{{ old('numbers') }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card custom--card">
                <div class="card-body">
                    <div class="form-group mb-3">
                        <label class="label-two">@lang('Load Local Template (Optional)')</label>
                        <select name="template_id" id="campaignTemplatePicker" class="form--control form-two">
                            <option value="">@lang('-- Custom Message Below --')</option>
                            @foreach ($templates as $tpl)
                                <option value="{{ $tpl->id }}" @selected(old('template_id', $campaign->template_id) == $tpl->id)>
                                    {{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @include('Template::user.wa_web.partials.rich_composer', [
                        'composerId'   => 'waCampaignComposer',
                        'previewId'    => 'waCampaignPreview',
                        'selectedType' => old('type', $campaign->message_type ?: 'text'),
                        'metaValues'   => $campMeta,
                    ])

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn--base btn-shadow flex-grow-1">
                            <i class="las la-calendar-check"></i> {{ $isEdit ? __('Save Campaign Changes') : __('Schedule Campaign') }}
                        </button>
                        <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark">@lang('Cancel')</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="sticky-top" style="top: 85px; z-index: 1;">
                @include('Template::user.wa_web.partials.phone_preview', [
                    'previewId'   => 'waCampaignPreview',
                    'initialType' => old('type', $campaign->message_type ?: 'text'),
                    'initialMeta' => $campMeta,
                ])
            </div>
        </div>
    </div>
</form>

@push('script')
    <script>
        (function($) {
            "use strict";
            const templatesMap = @json($templatesJson);
            $('#waCampaignForm').find('[name="template_id"]').on('change', function() {
                const tplId = $(this).val();
                if (tplId && templatesMap[tplId] && window.WaWebRichComposer?.instances?.waCampaignComposer) {
                    window.WaWebRichComposer.instances.waCampaignComposer.setTemplate(templatesMap[tplId]);
                }
            });
        })(jQuery);
    </script>
@endpush
