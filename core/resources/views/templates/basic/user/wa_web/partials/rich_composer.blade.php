@php
    $composerId     = $composerId ?? 'waRichComposerMain';
    $previewId      = $previewId ?? 'waPhonePreviewMain';
    $inputPrefix    = $inputPrefix ?? 'meta';
    $typeInputName  = $typeInputName ?? 'type';
    $mediaInputName = $mediaInputName ?? 'media';
    $selectedType   = old($typeInputName, $selectedType ?? 'text');
    $metaValues     = old($inputPrefix, is_array($metaValues ?? null) ? $metaValues : []);
    $allowedTypes   = $allowedTypes ?? ['text', 'image', 'video', 'audio', 'document', 'location', 'poll'];

    $typeLabels = [
        'text'     => ['label' => 'Text', 'icon' => 'las la-font'],
        'image'    => ['label' => 'Image', 'icon' => 'las la-image'],
        'video'    => ['label' => 'Video', 'icon' => 'las la-video'],
        'audio'    => ['label' => 'Audio', 'icon' => 'las la-microphone'],
        'document' => ['label' => 'Document', 'icon' => 'las la-file-alt'],
        'location' => ['label' => 'Location', 'icon' => 'las la-map-marker'],
        'poll'     => ['label' => 'Poll', 'icon' => 'las la-poll'],
    ];

    $textBody    = $metaValues['body'] ?? '';
    $captionText = $metaValues['caption'] ?? '';
    $pollValues  = array_values(array_filter((array) ($metaValues['poll_values'] ?? []), fn ($v) => trim((string) $v) !== ''));
    if (count($pollValues) < 2) {
        $pollValues = ['', ''];
    }
    $existingMediaUrl = $metaValues['media_url'] ?? (!empty($metaValues['media_path']) ? \App\Services\WaWeb\MediaStorage::toUrl($metaValues['media_path']) : '');
@endphp

<div class="wa-rich-composer" id="{{ $composerId }}"
    data-preview-id="{{ $previewId }}"
    data-existing-media-url="{{ $existingMediaUrl }}"
    data-existing-doc-name="{{ $metaValues['document_name'] ?? '' }}">

    <input type="hidden" name="{{ $typeInputName }}" value="{{ $selectedType }}" data-wa-type-input>

    {{-- Message Type Selector Tabs --}}
    <div class="wa-type-tabs mb-3" role="tablist">
        @foreach ($allowedTypes as $typeKey)
            @php $info = $typeLabels[$typeKey] ?? ['label' => ucfirst($typeKey), 'icon' => 'las la-comment']; @endphp
            <button type="button"
                class="wa-type-tab-btn {{ $selectedType === $typeKey ? 'active' : '' }}"
                data-wa-type-btn="{{ $typeKey }}">
                <i class="{{ $info['icon'] }}"></i>
                <span>@lang($info['label'])</span>
            </button>
        @endforeach
    </div>

    {{-- Formatting & Shortcode Bar (for text / caption / poll question) --}}
    <div class="wa-composer-toolbar mb-2 {{ in_array($selectedType, ['audio', 'location'], true) ? 'd-none' : '' }}" data-wa-toolbar>
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-secondary" data-wa-wrap="*" title="@lang('Bold')"><strong>B</strong></button>
            <button type="button" class="btn btn-outline-secondary" data-wa-wrap="_" title="@lang('Italic')"><em>I</em></button>
            <button type="button" class="btn btn-outline-secondary" data-wa-wrap="~" title="@lang('Strikethrough')"><del>S</del></button>
            <button type="button" class="btn btn-outline-secondary" data-wa-wrap="```" title="@lang('Monospace')"><code>&lt;/&gt;</code></button>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 ms-auto">
            <span class="text-muted fs-12 me-1">@lang('Variables:')</span>
            <button type="button" class="btn btn-sm btn--outline-base py-0 px-2" data-wa-insert="@{{name}}">@{{name}}</button>
            <button type="button" class="btn btn-sm btn--outline-base py-0 px-2" data-wa-insert="@{{phone}}">@{{phone}}</button>
        </div>
    </div>

    {{-- Text Section --}}
    <div class="wa-pane {{ $selectedType === 'text' ? '' : 'd-none' }}" data-wa-pane="text">
        <div class="form-group">
            <label class="label-two">@lang('Message Body')*</label>
            <textarea name="{{ $inputPrefix }}[body]" rows="5" class="form--control form-two"
                data-wa-field="body" placeholder="{{ __('Hi') }} @{{name}}, {{ __('write your WhatsApp message...') }}">{{ $textBody }}</textarea>
        </div>
    </div>

    {{-- Image Section --}}
    <div class="wa-pane {{ $selectedType === 'image' ? '' : 'd-none' }}" data-wa-pane="image">
        <div class="form-group">
            <label class="label-two">@lang('Image File') <small class="text-muted">(JPG, PNG, WEBP, GIF — max 16MB)</small></label>
            <input type="file" name="{{ $mediaInputName }}" accept="image/*" class="form--control form-two" data-wa-file="image" {{ $selectedType === 'image' ? '' : 'disabled' }}>
        </div>
        <div class="form-group">
            <label class="label-two">@lang('Caption (Optional)')</label>
            <textarea name="{{ $inputPrefix }}[caption]" rows="3" class="form--control form-two" data-wa-field="caption" {{ $selectedType === 'image' ? '' : 'disabled' }} placeholder="@lang('Add image caption...')">{{ $captionText }}</textarea>
        </div>
    </div>

    {{-- Video Section --}}
    <div class="wa-pane {{ $selectedType === 'video' ? '' : 'd-none' }}" data-wa-pane="video">
        <div class="form-group">
            <label class="label-two">@lang('Video File') <small class="text-muted">(MP4, MOV, WEBM — max 25MB)</small></label>
            <input type="file" name="{{ $mediaInputName }}" accept="video/*" class="form--control form-two" data-wa-file="video" {{ $selectedType === 'video' ? '' : 'disabled' }}>
        </div>
        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="{{ $composerId }}GifSwitch"
                name="{{ $inputPrefix }}[gifPlayback]" value="1" data-wa-field="gifPlayback"
                @checked(!empty($metaValues['gifPlayback'])) {{ $selectedType === 'video' ? '' : 'disabled' }}>
            <label class="form-check-label" for="{{ $composerId }}GifSwitch">@lang('Send as looping GIF (gifPlayback)')</label>
        </div>
        <div class="form-group">
            <label class="label-two">@lang('Caption (Optional)')</label>
            <textarea name="{{ $inputPrefix }}[caption]" rows="3" class="form--control form-two" data-wa-field="caption" {{ $selectedType === 'video' ? '' : 'disabled' }} placeholder="@lang('Add video caption...')">{{ $captionText }}</textarea>
        </div>
    </div>

    {{-- Audio Section --}}
    <div class="wa-pane {{ $selectedType === 'audio' ? '' : 'd-none' }}" data-wa-pane="audio">
        <div class="form-group">
            <label class="label-two">@lang('Audio / Voice File') <small class="text-muted">(MP3, OGG, WAV, M4A — max 16MB)</small></label>
            <input type="file" name="{{ $mediaInputName }}" accept="audio/*" class="form--control form-two" data-wa-file="audio" {{ $selectedType === 'audio' ? '' : 'disabled' }}>
        </div>
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" id="{{ $composerId }}PttSwitch"
                name="{{ $inputPrefix }}[ptt]" value="1" data-wa-field="ptt"
                @checked(!empty($metaValues['ptt'])) {{ $selectedType === 'audio' ? '' : 'disabled' }}>
            <label class="form-check-label" for="{{ $composerId }}PttSwitch">@lang('Send as Voice Note (Push-to-Talk waveform)')</label>
        </div>
    </div>

    {{-- Document Section --}}
    <div class="wa-pane {{ $selectedType === 'document' ? '' : 'd-none' }}" data-wa-pane="document">
        <div class="form-group">
            <label class="label-two">@lang('Document File') <small class="text-muted">(PDF, DOCX, XLSX, ZIP — max 25MB)</small></label>
            <input type="file" name="{{ $mediaInputName }}" class="form--control form-two" data-wa-file="document" {{ $selectedType === 'document' ? '' : 'disabled' }}>
        </div>
        <div class="form-group">
            <label class="label-two">@lang('Display File Name (Optional)')</label>
            <input type="text" name="{{ $inputPrefix }}[document_name]" class="form--control form-two"
                data-wa-field="document_name" value="{{ $metaValues['document_name'] ?? '' }}"
                placeholder="@lang('e.g. Price-List-2026.pdf')" {{ $selectedType === 'document' ? '' : 'disabled' }}>
        </div>
        <div class="form-group">
            <label class="label-two">@lang('Caption (Optional)')</label>
            <textarea name="{{ $inputPrefix }}[caption]" rows="3" class="form--control form-two" data-wa-field="caption" {{ $selectedType === 'document' ? '' : 'disabled' }} placeholder="@lang('Add note for attachment...')">{{ $captionText }}</textarea>
        </div>
    </div>

    {{-- Location Section --}}
    <div class="wa-pane {{ $selectedType === 'location' ? '' : 'd-none' }}" data-wa-pane="location">
        <div class="row gy-3">
            <div class="col-md-6">
                <div class="form-group">
                    <label class="label-two">@lang('Latitude')*</label>
                    <input type="number" step="any" name="{{ $inputPrefix }}[latitude]" class="form--control form-two"
                        data-wa-field="latitude" value="{{ $metaValues['latitude'] ?? '' }}" placeholder="e.g. 25.204849"
                        {{ $selectedType === 'location' ? '' : 'disabled' }}>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label class="label-two">@lang('Longitude')*</label>
                    <input type="number" step="any" name="{{ $inputPrefix }}[longitude]" class="form--control form-two"
                        data-wa-field="longitude" value="{{ $metaValues['longitude'] ?? '' }}" placeholder="e.g. 55.270783"
                        {{ $selectedType === 'location' ? '' : 'disabled' }}>
                </div>
            </div>
        </div>
        <small class="text-muted d-block mt-1">
            <i class="las la-info-circle"></i> @lang('Right-click any point on Google Maps to copy exact latitude and longitude coordinates.')
        </small>
    </div>

    {{-- Poll Section --}}
    <div class="wa-pane {{ $selectedType === 'poll' ? '' : 'd-none' }}" data-wa-pane="poll">
        <div class="row gy-3">
            <div class="col-md-8">
                <div class="form-group">
                    <label class="label-two">@lang('Poll Question')*</label>
                    <input type="text" name="{{ $inputPrefix }}[poll_name]" class="form--control form-two"
                        data-wa-field="poll_name" value="{{ $metaValues['poll_name'] ?? '' }}"
                        placeholder="@lang('e.g. Which plan fits your team best?')" {{ $selectedType === 'poll' ? '' : 'disabled' }}>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-group">
                    <label class="label-two">@lang('Max Selectable')*</label>
                    <input type="number" min="1" max="12" name="{{ $inputPrefix }}[selectable_count]" class="form--control form-two"
                        data-wa-field="selectable_count" value="{{ $metaValues['selectable_count'] ?? 1 }}"
                        {{ $selectedType === 'poll' ? '' : 'disabled' }}>
                </div>
            </div>
        </div>
        <div class="form-group">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <label class="label-two mb-0">@lang('Poll Options (2 to 12)')*</label>
                <button type="button" class="btn btn-sm btn--outline-base" data-wa-add-poll-option>
                    <i class="las la-plus"></i> @lang('Add Option')
                </button>
            </div>
            <div class="d-flex flex-column gap-2" data-wa-poll-options>
                @foreach ($pollValues as $idx => $optVal)
                    <div class="input-group" data-wa-poll-row>
                        <span class="input-group-text">#{{ $idx + 1 }}</span>
                        <input type="text" name="{{ $inputPrefix }}[poll_values][]" class="form--control form-two"
                            data-wa-poll-input value="{{ $optVal }}" placeholder="@lang('Poll option text')"
                            {{ $selectedType === 'poll' ? '' : 'disabled' }}>
                        <button type="button" class="btn btn--danger" data-wa-remove-poll-option title="@lang('Remove')">&times;</button>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    @if ($existingMediaUrl)
        <div class="alert alert-info py-2 px-3 mt-2 fs-12 d-flex align-items-center justify-content-between" data-wa-existing-media-notice>
            <span><i class="las la-paperclip me-1"></i> @lang('Current uploaded media preserved unless you upload a new file.')</span>
            <a href="{{ $existingMediaUrl }}" target="_blank" class="fw-semibold text-decoration-underline">@lang('View Current File')</a>
        </div>
    @endif
</div>

@pushOnce('style')
    <style>
        .wa-type-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .wa-type-tab-btn {
            border: 1px solid rgba(130, 134, 139, 0.25);
            background: transparent;
            color: inherit;
            border-radius: 8px;
            padding: 7px 12px;
            font-size: 13px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .wa-type-tab-btn:hover {
            border-color: hsl(var(--base));
            color: hsl(var(--base));
        }
        .wa-type-tab-btn.active {
            background: hsl(var(--base));
            border-color: hsl(var(--base));
            color: #ffffff;
        }
        .wa-composer-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding: 6px 10px;
            border-radius: 8px;
            background: rgba(130, 134, 139, 0.08);
        }
    </style>
@endPushOnce

@pushOnce('script')
    <script>
        window.WaWebRichComposer = window.WaWebRichComposer || {
            instances: {},
            initAll() {
                document.querySelectorAll('.wa-rich-composer').forEach(el => {
                    if (el.dataset.initialized === '1') return;
                    this.initOne(el);
                });
            },
            initOne(root) {
                root.dataset.initialized = '1';
                const id = root.id;
                const previewId = root.dataset.previewId || '';
                const previewEl = previewId ? document.getElementById(previewId) : null;
                if (previewEl) previewEl.dataset.waComposerBound = '1';

                const typeInput = root.querySelector('[data-wa-type-input]');
                let objectUrl = null;
                let uploadedName = root.dataset.existingDocName || '';
                let mediaUrl = root.dataset.existingMediaUrl || '';
                let lastFocusedInput = root.querySelector('[data-wa-pane="text"] textarea');

                const switchType = (nextType, clearBlob = false) => {
                    typeInput.value = nextType;
                    root.querySelectorAll('[data-wa-type-btn]').forEach(btn => {
                        btn.classList.toggle('active', btn.dataset.waTypeBtn === nextType);
                    });

                    root.querySelectorAll('[data-wa-pane]').forEach(pane => {
                        const active = pane.dataset.waPane === nextType;
                        pane.classList.toggle('d-none', !active);
                        pane.querySelectorAll('input, textarea, select').forEach(inp => {
                            inp.disabled = !active;
                        });
                    });

                    const toolbar = root.querySelector('[data-wa-toolbar]');
                    if (toolbar) {
                        toolbar.classList.toggle('d-none', nextType === 'audio' || nextType === 'location');
                    }

                    const activeTextInput = root.querySelector(`[data-wa-pane="${nextType}"] textarea, [data-wa-pane="${nextType}"] input[data-wa-field="poll_name"]`);
                    if (activeTextInput) lastFocusedInput = activeTextInput;

                    if (clearBlob && objectUrl) {
                        URL.revokeObjectURL(objectUrl);
                        objectUrl = null;
                        mediaUrl = root.dataset.existingMediaUrl || '';
                    }
                    syncPreview();
                };

                const collectState = () => {
                    const type = typeInput.value || 'text';
                    const activePane = root.querySelector(`[data-wa-pane="${type}"]`);
                    const meta = { media_url: mediaUrl };
                    if (activePane) {
                        activePane.querySelectorAll('[data-wa-field]').forEach(el => {
                            const key = el.dataset.waField;
                            meta[key] = el.type === 'checkbox' ? el.checked : el.value;
                        });
                        if (type === 'document' && !meta.document_name && uploadedName) {
                            meta.document_name = uploadedName;
                        }
                        if (type === 'poll') {
                            meta.poll_values = Array.from(activePane.querySelectorAll('[data-wa-poll-input]'))
                                .map(i => i.value.trim())
                                .filter(Boolean);
                        }
                    }
                    return { type, meta };
                };

                const syncPreview = () => {
                    if (previewId && window.WaWebPhonePreview) {
                        window.WaWebPhonePreview.render(previewId, collectState());
                    }
                };

                root.querySelectorAll('[data-wa-type-btn]').forEach(btn => {
                    btn.addEventListener('click', () => switchType(btn.dataset.waTypeBtn));
                });

                root.addEventListener('focusin', e => {
                    if (e.target.matches('textarea, input[data-wa-field="poll_name"]')) {
                        lastFocusedInput = e.target;
                    }
                });

                root.addEventListener('input', e => {
                    if (e.target.matches('input, textarea, select')) {
                        syncPreview();
                    }
                });

                root.addEventListener('change', e => {
                    if (e.target.matches('input[type="file"][data-wa-file]')) {
                        const file = e.target.files && e.target.files[0];
                        if (objectUrl) URL.revokeObjectURL(objectUrl);
                        if (file) {
                            objectUrl = URL.createObjectURL(file);
                            mediaUrl = objectUrl;
                            uploadedName = file.name;
                            const docNameInp = root.querySelector('[data-wa-pane="document"] [data-wa-field="document_name"]');
                            if (docNameInp && !docNameInp.value.trim()) {
                                docNameInp.value = file.name;
                            }
                        } else {
                            mediaUrl = root.dataset.existingMediaUrl || '';
                        }
                        syncPreview();
                    } else if (e.target.matches('input[type="checkbox"]')) {
                        syncPreview();
                    }
                });

                // Formatting wrap buttons
                root.querySelectorAll('[data-wa-wrap]').forEach(btn => {
                    btn.addEventListener('click', () => {
                        if (!lastFocusedInput || lastFocusedInput.disabled) return;
                        const token = btn.dataset.waWrap;
                        const start = lastFocusedInput.selectionStart ?? lastFocusedInput.value.length;
                        const end = lastFocusedInput.selectionEnd ?? lastFocusedInput.value.length;
                        const selected = lastFocusedInput.value.slice(start, end) || 'text';
                        const before = lastFocusedInput.value.slice(0, start);
                        const after = lastFocusedInput.value.slice(end);
                        lastFocusedInput.value = `${before}${token}${selected}${token}${after}`;
                        lastFocusedInput.focus();
                        lastFocusedInput.setSelectionRange(start + token.length, start + token.length + selected.length);
                        syncPreview();
                    });
                });

                // Shortcode pills
                root.querySelectorAll('[data-wa-insert]').forEach(btn => {
                    btn.addEventListener('click', () => {
                        if (!lastFocusedInput || lastFocusedInput.disabled) return;
                        const token = btn.dataset.waInsert;
                        const start = lastFocusedInput.selectionStart ?? lastFocusedInput.value.length;
                        const end = lastFocusedInput.selectionEnd ?? lastFocusedInput.value.length;
                        const before = lastFocusedInput.value.slice(0, start);
                        const after = lastFocusedInput.value.slice(end);
                        lastFocusedInput.value = `${before}${token}${after}`;
                        lastFocusedInput.focus();
                        lastFocusedInput.setSelectionRange(start + token.length, start + token.length);
                        syncPreview();
                    });
                });

                // Poll dynamic options
                const pollContainer = root.querySelector('[data-wa-poll-options]');
                const reindexPoll = () => {
                    if (!pollContainer) return;
                    pollContainer.querySelectorAll('[data-wa-poll-row]').forEach((row, i) => {
                        const badge = row.querySelector('.input-group-text');
                        if (badge) badge.textContent = `#${i + 1}`;
                    });
                };

                const addBtn = root.querySelector('[data-wa-add-poll-option]');
                if (addBtn && pollContainer) {
                    addBtn.addEventListener('click', () => {
                        const rows = pollContainer.querySelectorAll('[data-wa-poll-row]');
                        if (rows.length >= 12) return;
                        const clone = rows[0].cloneNode(true);
                        const inp = clone.querySelector('[data-wa-poll-input]');
                        if (inp) {
                            inp.value = '';
                            inp.disabled = false;
                        }
                        pollContainer.appendChild(clone);
                        reindexPoll();
                        syncPreview();
                    });

                    pollContainer.addEventListener('click', e => {
                        if (!e.target.closest('[data-wa-remove-poll-option]')) return;
                        const rows = pollContainer.querySelectorAll('[data-wa-poll-row]');
                        if (rows.length <= 2) return;
                        e.target.closest('[data-wa-poll-row]').remove();
                        reindexPoll();
                        syncPreview();
                    });
                }

                // Public API for downstream template hydration (Phase 2 & Phase 3)
                const api = {
                    setTemplate(tpl) {
                        if (!tpl) return;
                        const meta = tpl.meta || {};
                        mediaUrl = tpl.media_url || meta.media_url || '';
                        uploadedName = meta.document_name || '';
                        root.dataset.existingMediaUrl = mediaUrl;
                        root.dataset.existingDocName = uploadedName;

                        const nextType = tpl.type || 'text';
                        switchType(nextType, false);

                        const pane = root.querySelector(`[data-wa-pane="${nextType}"]`);
                        if (pane) {
                            pane.querySelectorAll('[data-wa-field]').forEach(el => {
                                const k = el.dataset.waField;
                                if (el.type === 'checkbox') {
                                    el.checked = Boolean(meta[k]);
                                } else if (meta[k] !== undefined && meta[k] !== null) {
                                    el.value = meta[k];
                                } else if ((k === 'body' || k === 'caption') && tpl.body) {
                                    el.value = tpl.body;
                                }
                            });
                            if (nextType === 'poll' && Array.isArray(meta.poll_values) && pollContainer) {
                                const vals = meta.poll_values.length >= 2 ? meta.poll_values : ['', ''];
                                const proto = pollContainer.querySelector('[data-wa-poll-row]').cloneNode(true);
                                pollContainer.innerHTML = '';
                                vals.forEach(v => {
                                    const row = proto.cloneNode(true);
                                    const inp = row.querySelector('[data-wa-poll-input]');
                                    inp.value = v;
                                    inp.disabled = false;
                                    pollContainer.appendChild(row);
                                });
                                reindexPoll();
                            }
                        }
                        syncPreview();
                    },
                    getState: collectState,
                    refresh: syncPreview,
                };

                this.instances[id] = api;
                switchType(typeInput.value || 'text');
            }
        };
        document.addEventListener('DOMContentLoaded', () => window.WaWebRichComposer.initAll());
    </script>
@endPushOnce
