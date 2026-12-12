@php
    $isEdit = $drip->exists;
    $actionUrl = $isEdit ? route('user.wa_web.drip.update', $drip->id) : route('user.wa_web.drip.store');

    $currentMode = old('drip_mode', $drip->drip_mode ?: 'daily_batch');
    $isRotation  = (bool) old('is_device_rotation', $drip->is_device_rotation);
    $selectedDevIds = (array) old('device_ids', $drip->device_ids ?? ($drip->wa_device_id ? [$drip->wa_device_id] : []));

    $rawMsgType = old('message_type', $drip->message_type ?: 'text');
    $msgSourceMode = in_array($rawMsgType, ['template', 'template_rotation'], true) ? $rawMsgType : 'composer';
    $composerType1 = $msgSourceMode === 'composer' ? $rawMsgType : 'text';
    $selectedTplIds = (array) old('template_ids', $drip->template_ids ?? []);

    $hasSecond = (bool) old('has_second_message', $drip->has_second_message);
    $rawSecType = old('second_message_type', $drip->second_message_type ?: 'text');
    $secSourceMode = $rawSecType === 'template' ? 'template' : 'composer';
    $composerType2 = $secSourceMode === 'composer' ? $rawSecType : 'text';

    $stepsData = old('steps', !empty($drip->steps_json) ? $drip->steps_json : [
        ['delay_hours' => 0, 'template_id' => '', 'message' => ''],
    ]);
@endphp

<form action="{{ $actionUrl }}" method="POST" enctype="multipart/form-data" id="waDripForm">
    @csrf
    <div class="row gy-4">
        <div class="col-lg-7">
            {{-- Basic & Engine Settings --}}
            <div class="card custom--card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="las la-sliders-h text--base me-1"></i> @lang('Campaign Setup & Anti-Ban Limits')</h6>
                </div>
                <div class="card-body">
                    <div class="row gy-3">
                        <div class="col-md-7">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Campaign Title')*</label>
                                <input type="text" name="title" class="form--control form-two"
                                    value="{{ old('title', $drip->title) }}" placeholder="@lang('e.g. Q1 Lead Follow-Up Drip')" required>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Execution Engine')</label>
                                <select name="drip_mode" id="waDripModeSelect" data-wa-el="drip-mode" class="form--control form-two">
                                    <option value="daily_batch" @selected($currentMode === 'daily_batch')>@lang('Daily Batch (whatsml Anti-Ban)')</option>
                                    <option value="sequence" @selected($currentMode === 'sequence')>@lang('Multi-Step Timed Sequence')</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Daily Quota (Msgs/Day)')*</label>
                                <input type="number" name="messages_per_day" min="1" max="10000" class="form--control form-two"
                                    value="{{ old('messages_per_day', $drip->messages_per_day ?: 50) }}" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Min Delay (Seconds)')*</label>
                                <input type="number" name="delay_min" min="1" max="120" class="form--control form-two"
                                    value="{{ old('delay_min', $drip->delay_min ?: 5) }}" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Max Delay (Seconds)')*</label>
                                <input type="number" name="delay_max" min="1" max="300" class="form--control form-two"
                                    value="{{ old('delay_max', $drip->delay_max ?: 15) }}" required>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Start / Next Run At (Optional)')</label>
                                <input type="datetime-local" name="scheduled_at" class="form--control form-two"
                                    value="{{ old('scheduled_at', $drip->next_run_at ? $drip->next_run_at->format('Y-m-d\TH:i') : '') }}">
                                <small class="text-muted">@lang('Leave blank to start on the next cron tick.')</small>
                            </div>
                        </div>

                        <div class="col-md-6 d-flex align-items-center pt-md-4">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_device_rotation" value="0">
                                <input class="form-check-input" type="checkbox" id="waDripDeviceRotSwitch" data-wa-el="dev-rot-switch" name="is_device_rotation" value="1" @checked($isRotation)>
                                <label class="form-check-label fw-semibold" for="waDripDeviceRotSwitch">
                                    @lang('Enable Multi-Device Round-Robin Rotation')
                                </label>
                            </div>
                        </div>

                        {{-- Single Device Selector --}}
                        <div class="col-12 {{ $isRotation ? 'd-none' : '' }}" id="waDripSingleDeviceBox">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('WhatsApp Web Device')*</label>
                                <select name="wa_device_id" class="form--control form-two">
                                    @foreach ($devices as $dev)
                                        <option value="{{ $dev->id }}" @selected(old('wa_device_id', $drip->wa_device_id) == $dev->id)>
                                            {{ __($dev->title) }} ({{ $dev->phone_number ?: $dev->session_id }}) — {{ strtoupper($dev->status) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- Multi-Device Checkboxes --}}
                        <div class="col-12 {{ $isRotation ? '' : 'd-none' }}" id="waDripMultiDeviceBox">
                            <label class="label-two">@lang('Select Devices to Rotate Across Contacts')*</label>
                            <div class="row g-2">
                                @foreach ($devices as $dev)
                                    <div class="col-md-6">
                                        <label class="border rounded p-2 d-flex align-items-center gap-2 w-100" style="cursor:pointer;">
                                            <input type="checkbox" name="device_ids[]" value="{{ $dev->id }}" @checked(in_array($dev->id, $selectedDevIds))>
                                            <div>
                                                <div class="fw-semibold fs-13">{{ __($dev->title) }}</div>
                                                <div class="fs-11 text-muted">{{ $dev->phone_number ?: $dev->session_id }} ({{ $dev->status }})</div>
                                            </div>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Recipients Section --}}
            <div class="card custom--card mb-4">
                <div class="card-header">
                    <h6 class="mb-0">
                        <i class="las la-users text--base me-1"></i>
                        {{ $isEdit ? __('Append New Recipients (Optional)') : __('Target Recipients') }}
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Select Audience Group')</label>
                                <select name="wa_web_group_id" class="form--control form-two">
                                    <option value="">@lang('-- None / Use manual or file --')</option>
                                    @foreach ($groups as $grp)
                                        <option value="{{ $grp->id }}" @selected(old('wa_web_group_id', $isEdit ? '' : $drip->wa_web_group_id) == $grp->id)>
                                            {{ __($grp->name) }} ({{ $grp->customers_count }})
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
                                <label class="label-two">@lang('Or Paste Numbers (one per line, optionally "Name, Phone")')</label>
                                <textarea name="numbers" rows="3" class="form--control form-two" placeholder="Ahmed, 919876543210&#10;971501234567">{{ old('numbers') }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- DAILY BATCH MESSAGES --}}
            <div id="waDripDailyMessageSection" class="{{ $currentMode === 'daily_batch' ? '' : 'd-none' }}">
                <div class="card custom--card mb-4">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h6 class="mb-0"><i class="las la-comment-dots text--base me-1"></i> @lang('Primary Message (#1)')</h6>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn {{ $msgSourceMode === 'composer' ? 'btn--base' : 'btn-outline-secondary' }}" data-msg1-mode="composer">@lang('Direct / Rich Message')</button>
                            <button type="button" class="btn {{ $msgSourceMode === 'template' ? 'btn--base' : 'btn-outline-secondary' }}" data-msg1-mode="template">@lang('Single Template')</button>
                            <button type="button" class="btn {{ $msgSourceMode === 'template_rotation' ? 'btn--base' : 'btn-outline-secondary' }}" data-msg1-mode="template_rotation">@lang('Template Rotation')</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="waMsg1ComposerWrap" class="{{ $msgSourceMode === 'composer' ? '' : 'd-none' }}">
                            @include('Template::user.wa_web.partials.rich_composer', [
                                'composerId'     => 'waDripComposer1',
                                'previewId'      => 'waDripPhonePreview',
                                'inputPrefix'    => 'meta',
                                'typeInputName'  => 'message_type',
                                'mediaInputName' => 'media',
                                'selectedType'   => $composerType1,
                                'metaValues'     => $drip->meta ?? [],
                            ])
                        </div>

                        <div id="waMsg1TemplateWrap" class="{{ $msgSourceMode === 'template' ? '' : 'd-none' }}">
                            <input type="hidden" name="message_type" value="template" id="waMsg1TplTypeInput" data-wa-el="msg1-tpl-type" {{ $msgSourceMode === 'template' ? '' : 'disabled' }}>
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Select Active Template')*</label>
                                <select name="template_id" id="waDripTemplateSelect" data-wa-el="msg1-tpl-select" class="form--control form-two" {{ $msgSourceMode === 'template' ? '' : 'disabled' }}>
                                    <option value="">@lang('-- Choose Template --')</option>
                                    @foreach ($templates as $tpl)
                                        <option value="{{ $tpl->id }}" @selected(old('template_id', $drip->template_id) == $tpl->id)>
                                            {{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div id="waMsg1RotationWrap" class="{{ $msgSourceMode === 'template_rotation' ? '' : 'd-none' }}">
                            <input type="hidden" name="message_type" value="template_rotation" id="waMsg1RotTypeInput" data-wa-el="msg1-rot-type" {{ $msgSourceMode === 'template_rotation' ? '' : 'disabled' }}>
                            <label class="label-two">@lang('Pick Multiple Templates to Rotate Round-Robin')*</label>
                            <div class="row g-2">
                                @forelse ($templates as $tpl)
                                    <div class="col-md-6">
                                        <label class="border rounded p-2 d-flex align-items-center gap-2 w-100" style="cursor:pointer;">
                                            <input type="checkbox" name="template_ids[]" value="{{ $tpl->id }}" class="wa-rot-tpl-chk"
                                                @checked(in_array($tpl->id, $selectedTplIds)) {{ $msgSourceMode === 'template_rotation' ? '' : 'disabled' }}>
                                            <div>
                                                <div class="fw-semibold fs-13">{{ __($tpl->title) }}</div>
                                                <span class="badge badge--info fs-10">{{ strtoupper($tpl->type) }}</span>
                                            </div>
                                        </label>
                                    </div>
                                @empty
                                    <div class="col-12 text-muted fs-13">@lang('Create Local Templates first to enable template rotation.')</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Optional 2nd Follow-up Message --}}
                <div class="card custom--card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="has_second_message" value="0">
                            <input class="form-check-input" type="checkbox" id="waDripSecondSwitch" data-wa-el="sec-switch" name="has_second_message" value="1" @checked($hasSecond)>
                            <label class="form-check-label fw-semibold" for="waDripSecondSwitch">
                                @lang('Send Immediate 2nd Follow-up Message (2-4s after Msg #1)')
                            </label>
                        </div>
                        <div class="btn-group btn-group-sm {{ $hasSecond ? '' : 'd-none' }}" id="waMsg2ModeBtns">
                            <button type="button" class="btn {{ $secSourceMode === 'composer' ? 'btn--base' : 'btn-outline-secondary' }}" data-msg2-mode="composer">@lang('Direct Message')</button>
                            <button type="button" class="btn {{ $secSourceMode === 'template' ? 'btn--base' : 'btn-outline-secondary' }}" data-msg2-mode="template">@lang('Saved Template')</button>
                        </div>
                    </div>
                    <div class="card-body {{ $hasSecond ? '' : 'd-none' }}" id="waDripSecondBody">
                        <div id="waMsg2ComposerWrap" class="{{ $secSourceMode === 'composer' ? '' : 'd-none' }}">
                            @include('Template::user.wa_web.partials.rich_composer', [
                                'composerId'     => 'waDripComposer2',
                                'previewId'      => 'waDripSecPreview',
                                'inputPrefix'    => 'second_meta',
                                'typeInputName'  => 'second_message_type',
                                'mediaInputName' => 'second_media',
                                'selectedType'   => $composerType2,
                                'metaValues'     => $drip->second_meta ?? [],
                            ])
                        </div>

                        <div id="waMsg2TemplateWrap" class="{{ $secSourceMode === 'template' ? '' : 'd-none' }}">
                            <input type="hidden" name="second_message_type" value="template" id="waMsg2TplTypeInput" data-wa-el="msg2-tpl-type" {{ ($hasSecond && $secSourceMode === 'template') ? '' : 'disabled' }}>
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Follow-up Template')*</label>
                                <select name="second_template_id" id="waDripSecTemplateSelect" data-wa-el="msg2-tpl-select" class="form--control form-two" {{ ($hasSecond && $secSourceMode === 'template') ? '' : 'disabled' }}>
                                    <option value="">@lang('-- Choose Follow-up Template --')</option>
                                    @foreach ($templates as $tpl)
                                        <option value="{{ $tpl->id }}" @selected(old('second_template_id', $drip->second_template_id) == $tpl->id)>
                                            {{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- MULTI-STEP TIMED SEQUENCE --}}
            <div id="waDripSequenceSection" class="{{ $currentMode === 'sequence' ? '' : 'd-none' }}">
                <input type="hidden" name="message_type" value="text" id="waSeqDummyMsgType" data-wa-el="seq-dummy-type" {{ $currentMode === 'sequence' ? '' : 'disabled' }}>
                <div class="card custom--card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="las la-stream text--base me-1"></i> @lang('Timed Follow-up Sequence Steps')</h6>
                        <button type="button" class="btn btn-sm btn--outline-base" id="waAddSeqStepBtn">
                            <i class="las la-plus"></i> @lang('Add Step')
                        </button>
                    </div>
                    <div class="card-body d-flex flex-column gap-3" id="waSeqStepsContainer">
                        @foreach ($stepsData as $sIdx => $step)
                            <div class="border rounded p-3 wa-seq-step-row">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong class="wa-seq-step-label">@lang('Step') #{{ $sIdx + 1 }}</strong>
                                    <button type="button" class="btn btn--danger btn-sm wa-remove-seq-step">&times;</button>
                                </div>
                                <div class="row gy-2">
                                    <div class="col-md-4">
                                        <label class="label-two fs-12">@lang('Delay (Hours after prev step)')</label>
                                        <input type="number" name="steps[{{ $sIdx }}][delay_hours]" min="0" max="720"
                                            class="form--control form-two" value="{{ $step['delay_hours'] ?? 24 }}" {{ $currentMode === 'sequence' ? '' : 'disabled' }}>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="label-two fs-12">@lang('Use Local Template (Optional)')</label>
                                        <select name="steps[{{ $sIdx }}][template_id]" class="form--control form-two" {{ $currentMode === 'sequence' ? '' : 'disabled' }}>
                                            <option value="">@lang('-- Custom Text Below --')</option>
                                            @foreach ($templates as $tpl)
                                                <option value="{{ $tpl->id }}" @selected(($step['template_id'] ?? '') == $tpl->id)>
                                                    {{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="label-two fs-12">{{ __('Fallback Message (supports') }} @{{name}}, @{{phone}})</label>
                                        <textarea name="steps[{{ $sIdx }}][message]" rows="2" class="form--control form-two"
                                            {{ $currentMode === 'sequence' ? '' : 'disabled' }}>{{ $step['message'] ?? '' }}</textarea>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn--base btn-shadow flex-grow-1">
                    <i class="las la-rocket"></i> {{ $isEdit ? __('Save Drip Changes') : __('Launch Drip Campaign') }}
                </button>
                <a href="{{ route('user.wa_web.drip.index') }}" class="btn btn--dark">@lang('Cancel')</a>
            </div>
        </div>

        {{-- Right Sticky Live Previews --}}
        <div class="col-lg-5">
            <div class="sticky-top d-flex flex-column gap-3" style="top: 85px; z-index: 1;">
                @include('Template::user.wa_web.partials.phone_preview', [
                    'previewId'   => 'waDripPhonePreview',
                    'initialType' => $composerType1,
                    'initialMeta' => $drip->meta ?? [],
                ])
                <div id="waDripSecPreviewWrap" class="{{ ($currentMode === 'daily_batch' && $hasSecond) ? '' : 'd-none' }}">
                    @include('Template::user.wa_web.partials.phone_preview', [
                        'previewId'   => 'waDripSecPreview',
                        'initialType' => $composerType2,
                        'initialMeta' => $drip->second_meta ?? [],
                        'contactName' => 'Follow-Up Msg #2',
                    ])
                </div>
            </div>
        </div>
    </div>
</form>

@push('script')
<script>
    (function () {
        const formRoot = document.getElementById('waDripForm');
        if (!formRoot) return;
        const q = role => formRoot.querySelector(`[data-wa-el="${role}"]`);

        const templatesMap = @json($templatesJson);
        let msg1Mode = @json($msgSourceMode);
        let msg2Mode = @json($secSourceMode);

        const modeSel = q('drip-mode');
        const dailySec = document.getElementById('waDripDailyMessageSection');
        const seqSec = document.getElementById('waDripSequenceSection');
        const seqDummyType = q('seq-dummy-type');

        const devRotSwitch = q('dev-rot-switch');
        const singleDevBox = document.getElementById('waDripSingleDeviceBox');
        const multiDevBox = document.getElementById('waDripMultiDeviceBox');

        const secSwitch = q('sec-switch');
        const secBody = document.getElementById('waDripSecondBody');
        const secModeBtns = document.getElementById('waMsg2ModeBtns');
        const secPreviewWrap = document.getElementById('waDripSecPreviewWrap');

        function setMsg1Mode(nextMode) {
            msg1Mode = nextMode;
            formRoot.querySelectorAll('[data-msg1-mode]').forEach(btn => {
                const act = btn.dataset.msg1Mode === nextMode;
                btn.classList.toggle('btn--base', act);
                btn.classList.toggle('btn-outline-secondary', !act);
            });

            const compWrap = document.getElementById('waMsg1ComposerWrap');
            const tplWrap = document.getElementById('waMsg1TemplateWrap');
            const rotWrap = document.getElementById('waMsg1RotationWrap');

            compWrap.classList.toggle('d-none', nextMode !== 'composer');
            tplWrap.classList.toggle('d-none', nextMode !== 'template');
            rotWrap.classList.toggle('d-none', nextMode !== 'template_rotation');

            const isDaily = modeSel && modeSel.value === 'daily_batch';
            const typeInput1 = compWrap.querySelector('[data-wa-type-input]');
            if (typeInput1) typeInput1.disabled = !(isDaily && nextMode === 'composer');
            compWrap.querySelectorAll('[data-wa-pane]').forEach(p => {
                const pActive = !p.classList.contains('d-none') && isDaily && nextMode === 'composer';
                p.querySelectorAll('input, textarea, select').forEach(i => i.disabled = !pActive);
            });
            const msg1TplType = q('msg1-tpl-type');
            const msg1TplSel = q('msg1-tpl-select');
            const msg1RotType = q('msg1-rot-type');
            if (msg1TplType) msg1TplType.disabled = !(isDaily && nextMode === 'template');
            if (msg1TplSel) msg1TplSel.disabled = !(isDaily && nextMode === 'template');
            if (msg1RotType) msg1RotType.disabled = !(isDaily && nextMode === 'template_rotation');
            rotWrap.querySelectorAll('.wa-rot-tpl-chk').forEach(c => c.disabled = !(isDaily && nextMode === 'template_rotation'));

            refreshMsg1Preview();
        }

        function refreshMsg1Preview() {
            if (msg1Mode === 'composer') {
                const inst = window.WaWebRichComposer?.instances?.waDripComposer1;
                if (inst) inst.refresh();
                return;
            }
            if (msg1Mode === 'template') {
                const id = q('msg1-tpl-select')?.value;
                if (id && templatesMap[id] && window.WaWebPhonePreview) {
                    window.WaWebPhonePreview.render('waDripPhonePreview', templatesMap[id]);
                }
                return;
            }
            if (msg1Mode === 'template_rotation') {
                const checked = Array.from(formRoot.querySelectorAll('.wa-rot-tpl-chk:checked')).map(c => c.value);
                if (checked.length && templatesMap[checked[0]] && window.WaWebPhonePreview) {
                    window.WaWebPhonePreview.render('waDripPhonePreview', templatesMap[checked[0]]);
                }
            }
        }

        function setMsg2Mode(nextMode) {
            msg2Mode = nextMode;
            const enabled = Boolean(secSwitch?.checked) && modeSel?.value === 'daily_batch';
            formRoot.querySelectorAll('[data-msg2-mode]').forEach(btn => {
                const act = btn.dataset.msg2Mode === nextMode;
                btn.classList.toggle('btn--base', act);
                btn.classList.toggle('btn-outline-secondary', !act);
            });

            const compWrap = document.getElementById('waMsg2ComposerWrap');
            const tplWrap = document.getElementById('waMsg2TemplateWrap');
            compWrap.classList.toggle('d-none', nextMode !== 'composer');
            tplWrap.classList.toggle('d-none', nextMode !== 'template');

            const typeInput2 = compWrap.querySelector('[data-wa-type-input]');
            if (typeInput2) typeInput2.disabled = !(enabled && nextMode === 'composer');
            compWrap.querySelectorAll('[data-wa-pane]').forEach(p => {
                const pActive = !p.classList.contains('d-none') && enabled && nextMode === 'composer';
                p.querySelectorAll('input, textarea, select').forEach(i => i.disabled = !pActive);
            });
            const msg2TplType = q('msg2-tpl-type');
            const msg2TplSel = q('msg2-tpl-select');
            if (msg2TplType) msg2TplType.disabled = !(enabled && nextMode === 'template');
            if (msg2TplSel) msg2TplSel.disabled = !(enabled && nextMode === 'template');

            if (nextMode === 'template') {
                const id = msg2TplSel?.value;
                if (id && templatesMap[id] && window.WaWebPhonePreview) {
                    window.WaWebPhonePreview.render('waDripSecPreview', templatesMap[id]);
                }
            } else if (window.WaWebRichComposer?.instances?.waDripComposer2) {
                window.WaWebRichComposer.instances.waDripComposer2.refresh();
            }
        }

        function syncEngineMode() {
            const isDaily = !modeSel || modeSel.value === 'daily_batch';
            dailySec?.classList.toggle('d-none', !isDaily);
            seqSec?.classList.toggle('d-none', isDaily);
            if (seqDummyType) seqDummyType.disabled = isDaily;
            seqSec?.querySelectorAll('.wa-seq-step-row input, .wa-seq-step-row select, .wa-seq-step-row textarea')
                .forEach(el => el.disabled = isDaily);

            setMsg1Mode(msg1Mode);
            syncSecondSection();
        }

        function syncSecondSection() {
            const checked = Boolean(secSwitch?.checked);
            const show = checked && modeSel?.value === 'daily_batch';
            secBody?.classList.toggle('d-none', !checked);
            secModeBtns?.classList.toggle('d-none', !checked);
            secPreviewWrap?.classList.toggle('d-none', !show);
            setMsg2Mode(msg2Mode);
        }

        devRotSwitch?.addEventListener('change', () => {
            const rot = devRotSwitch.checked;
            singleDevBox?.classList.toggle('d-none', rot);
            multiDevBox?.classList.toggle('d-none', !rot);
        });

        modeSel?.addEventListener('change', syncEngineMode);
        secSwitch?.addEventListener('change', syncSecondSection);

        formRoot.querySelectorAll('[data-msg1-mode]').forEach(btn => {
            btn.addEventListener('click', () => setMsg1Mode(btn.dataset.msg1Mode));
        });
        formRoot.querySelectorAll('[data-msg2-mode]').forEach(btn => {
            btn.addEventListener('click', () => setMsg2Mode(btn.dataset.msg2Mode));
        });

        q('msg1-tpl-select')?.addEventListener('change', refreshMsg1Preview);
        formRoot.querySelectorAll('.wa-rot-tpl-chk').forEach(chk => chk.addEventListener('change', refreshMsg1Preview));
        q('msg2-tpl-select')?.addEventListener('change', () => setMsg2Mode('template'));

        // Sequence step add/remove
        const seqContainer = document.getElementById('waSeqStepsContainer');
        document.getElementById('waAddSeqStepBtn')?.addEventListener('click', () => {
            if (!seqContainer) return;
            const rows = seqContainer.querySelectorAll('.wa-seq-step-row');
            const idx = rows.length;
            const clone = rows[0].cloneNode(true);
            clone.querySelector('.wa-seq-step-label').textContent = 'Step #' + (idx + 1);
            clone.querySelectorAll('input, select, textarea').forEach(el => {
                el.name = el.name.replace(/\[\d+\]/, `[${idx}]`);
                if (el.tagName === 'TEXTAREA') el.value = '';
                else if (el.tagName === 'SELECT') el.selectedIndex = 0;
                else if (el.type === 'number') el.value = '24';
                el.disabled = false;
            });
            seqContainer.appendChild(clone);
        });

        seqContainer?.addEventListener('click', e => {
            if (!e.target.closest('.wa-remove-seq-step')) return;
            const rows = seqContainer.querySelectorAll('.wa-seq-step-row');
            if (rows.length <= 1) return;
            e.target.closest('.wa-seq-step-row').remove();
            seqContainer.querySelectorAll('.wa-seq-step-row').forEach((r, i) => {
                r.querySelector('.wa-seq-step-label').textContent = 'Step #' + (i + 1);
                r.querySelectorAll('input, select, textarea').forEach(el => {
                    el.name = el.name.replace(/\[\d+\]/, `[${i}]`);
                });
            });
        });

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => setTimeout(syncEngineMode, 20));
        } else {
            setTimeout(syncEngineMode, 20);
        }
    })();
</script>
@endpush
