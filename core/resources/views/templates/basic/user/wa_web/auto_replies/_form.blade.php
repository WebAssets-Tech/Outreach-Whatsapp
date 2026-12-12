@php
    $isEdit = $rule->exists;
    $actionUrl = $isEdit ? route('user.wa_web.auto_replies.update', $rule->id) : route('user.wa_web.auto_replies.store');
    $keywordsText = old('keywords_text', implode(', ', $rule->resolvedKeywords()));
    $msgType = old('message_type', $rule->message_type ?: 'text');
    $sourceMode = $msgType === 'template' ? 'template' : 'composer';
    $composerType = $sourceMode === 'composer' ? $msgType : 'text';
    $ruleMeta = $rule->meta ?? [
        'body'       => $rule->reply_text,
        'caption'    => $rule->reply_text,
        'media_path' => $rule->media_path,
    ];
@endphp

<form action="{{ $actionUrl }}" method="POST" enctype="multipart/form-data">
    @csrf
    <div class="row gy-4">
        <div class="col-lg-7">
            <div class="card custom--card mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="las la-bolt text--base me-1"></i> @lang('Trigger Keywords & Scope')</h6>
                </div>
                <div class="card-body">
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Device Scope')</label>
                                <select name="wa_device_id" class="form--control form-two">
                                    <option value="">@lang('All Devices')</option>
                                    @foreach ($devices as $dev)
                                        <option value="{{ $dev->id }}" @selected(old('wa_device_id', $rule->wa_device_id) == $dev->id)>
                                            {{ __($dev->title) }} ({{ $dev->phone_number }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Match Type')*</label>
                                <select name="match_type" class="form--control form-two">
                                    <option value="contains" @selected(old('match_type', $rule->match_type ?: 'contains') === 'contains')>@lang('Contains')</option>
                                    <option value="exact" @selected(old('match_type', $rule->match_type ?: 'contains') === 'exact')>@lang('Exact Match')</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" id="arActiveSwitch" name="is_active" value="1"
                                    @checked(old('is_active', $rule->exists ? $rule->is_active : true))>
                                <label class="form-check-label fw-semibold" for="arActiveSwitch">@lang('Active')</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Trigger Keywords (comma or newline separated for multiple triggers)')*</label>
                                <textarea name="keywords_text" rows="2" class="form--control form-two"
                                    placeholder="price, pricing, cost, quote" required>{{ $keywordsText }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card custom--card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="las la-reply text--base me-1"></i> @lang('Reply Payload')</h6>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn {{ $sourceMode === 'composer' ? 'btn--base' : 'btn-outline-secondary' }}" data-ar-mode="composer">@lang('Direct / Rich Message')</button>
                        <button type="button" class="btn {{ $sourceMode === 'template' ? 'btn--base' : 'btn-outline-secondary' }}" data-ar-mode="template">@lang('Saved Template')</button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="arComposerWrap" class="{{ $sourceMode === 'composer' ? '' : 'd-none' }}">
                        @include('Template::user.wa_web.partials.rich_composer', [
                            'composerId'     => 'waAutoReplyComposer',
                            'previewId'      => 'waAutoReplyPreview',
                            'inputPrefix'    => 'meta',
                            'typeInputName'  => 'message_type',
                            'mediaInputName' => 'media',
                            'selectedType'   => $composerType,
                            'metaValues'     => $ruleMeta,
                        ])
                    </div>

                    <div id="arTemplateWrap" class="{{ $sourceMode === 'template' ? '' : 'd-none' }}">
                        <input type="hidden" name="message_type" value="template" id="arTplTypeInput" data-ar-el="tpl-type" {{ $sourceMode === 'template' ? '' : 'disabled' }}>
                        <div class="form-group mb-0">
                            <label class="label-two">@lang('Choose Saved Local Template')*</label>
                            <select name="template_id" id="arTemplateSelect" data-ar-el="tpl-select" class="form--control form-two" {{ $sourceMode === 'template' ? '' : 'disabled' }}>
                                <option value="">@lang('-- Choose Template --')</option>
                                @foreach ($templates as $tpl)
                                    <option value="{{ $tpl->id }}" @selected(old('template_id', $rule->template_id) == $tpl->id)>
                                        {{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn--base btn-shadow flex-grow-1">
                            <i class="las la-save"></i> {{ $isEdit ? __('Update Auto Reply') : __('Create Auto Reply') }}
                        </button>
                        <a href="{{ route('user.wa_web.auto_replies.index') }}" class="btn btn--dark">@lang('Cancel')</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="sticky-top" style="top: 85px; z-index: 1;">
                @include('Template::user.wa_web.partials.phone_preview', [
                    'previewId'   => 'waAutoReplyPreview',
                    'initialType' => $composerType,
                    'initialMeta' => $ruleMeta,
                ])
            </div>
        </div>
    </div>
</form>

@push('script')
    <script>
        (function() {
            const templatesMap = @json($templatesJson);
            let mode = @json($sourceMode);

            function setMode(next) {
                mode = next;
                document.querySelectorAll('[data-ar-mode]').forEach(btn => {
                    const act = btn.dataset.arMode === next;
                    btn.classList.toggle('btn--base', act);
                    btn.classList.toggle('btn-outline-secondary', !act);
                });

                const compWrap = document.getElementById('arComposerWrap');
                const tplWrap = document.getElementById('arTemplateWrap');
                const tplTypeInput = tplWrap?.querySelector('[data-ar-el="tpl-type"]');
                const tplSel = tplWrap?.querySelector('[data-ar-el="tpl-select"]');
                compWrap.classList.toggle('d-none', next !== 'composer');
                tplWrap.classList.toggle('d-none', next !== 'template');

                const compType = compWrap.querySelector('[data-wa-type-input]');
                if (compType) compType.disabled = (next !== 'composer');
                compWrap.querySelectorAll('[data-wa-pane]').forEach(p => {
                    const pAct = !p.classList.contains('d-none') && next === 'composer';
                    p.querySelectorAll('input, textarea, select').forEach(i => i.disabled = !pAct);
                });
                if (tplTypeInput) tplTypeInput.disabled = (next !== 'template');
                if (tplSel) tplSel.disabled = (next !== 'template');

                if (next === 'template') {
                    const id = tplSel?.value;
                    if (id && templatesMap[id] && window.WaWebPhonePreview) {
                        window.WaWebPhonePreview.render('waAutoReplyPreview', templatesMap[id]);
                    }
                } else if (window.WaWebRichComposer?.instances?.waAutoReplyComposer) {
                    window.WaWebRichComposer.instances.waAutoReplyComposer.refresh();
                }
            }

            document.querySelectorAll('[data-ar-mode]').forEach(b => b.addEventListener('click', () => setMode(b.dataset.arMode)));
            document.querySelector('[data-ar-el="tpl-select"]')?.addEventListener('change', () => setMode('template'));
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => setTimeout(() => setMode(mode), 25));
            } else {
                setTimeout(() => setMode(mode), 25);
            }
        })();
    </script>
@endpush
