@php
    $previewId   = $previewId ?? 'waPhonePreviewMain';
    $initialType = $initialType ?? 'text';
    $initialMeta = is_array($initialMeta ?? null) ? $initialMeta : [];
    $contactName = $contactName ?? 'Customer';
@endphp

<div class="wa-phone-preview-card card custom--card" id="{{ $previewId }}" data-initial-type="{{ $initialType }}" data-initial-meta='@json($initialMeta)'>
    <div class="card-header d-flex align-items-center justify-content-between py-2">
        <span class="fw-semibold fs-14"><i class="lab la-whatsapp text-success me-1"></i> @lang('Live WhatsApp Preview')</span>
        <span class="badge badge--info text-uppercase" data-wa-preview-badge>{{ strtoupper($initialType) }}</span>
    </div>
    <div class="card-body d-flex justify-content-center p-3">
        <div class="wa-mockup-frame">
            <div class="wa-mockup-status-bar">
                <span>{{ now()->format('g:i') }}</span>
                <span class="d-flex gap-1 align-items-center">
                    <i class="las la-signal"></i>
                    <i class="las la-wifi"></i>
                    <i class="las la-battery-full"></i>
                </span>
            </div>
            <div class="wa-mockup-header">
                <i class="las la-arrow-left fs-18"></i>
                <div class="wa-mockup-avatar">
                    <i class="las la-user"></i>
                </div>
                <div class="flex-grow-1 overflow-hidden">
                    <div class="wa-mockup-contact text-truncate">{{ $contactName }}</div>
                    <div class="wa-mockup-subtext">@lang('online')</div>
                </div>
                <div class="d-flex gap-2 fs-16 opacity-75">
                    <i class="las la-video"></i>
                    <i class="las la-phone"></i>
                </div>
            </div>

            <div class="wa-mockup-canvas">
                <div class="wa-mockup-day-pill">@lang('TODAY')</div>
                <div class="wa-mockup-bubble">
                    <div class="wa-mockup-content" data-wa-preview-body></div>
                    <div class="wa-mockup-time">
                        <span>{{ now()->format('g:i A') }}</span>
                        <i class="las la-check-double text-info"></i>
                    </div>
                </div>
            </div>

            <div class="wa-mockup-footer">
                <i class="lar la-smile"></i>
                <span class="flex-grow-1 text-muted fs-12">@lang('Type a message...')</span>
                <i class="las la-paperclip"></i>
                <span class="wa-mockup-mic"><i class="las la-microphone"></i></span>
            </div>
        </div>
    </div>
</div>

@pushOnce('style')
    <style>
        .wa-mockup-frame {
            width: 100%;
            max-width: 340px;
            border-radius: 24px;
            overflow: hidden;
            border: 4px solid #1f2937;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.16);
            background: #efeae2;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #111b21;
        }
        .wa-mockup-status-bar {
            background: #075e54;
            color: #ffffff;
            font-size: 11px;
            padding: 4px 14px 2px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .wa-mockup-header {
            background: #075e54;
            color: #ffffff;
            padding: 8px 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .wa-mockup-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .wa-mockup-contact {
            font-size: 13px;
            font-weight: 600;
            line-height: 1.2;
        }
        .wa-mockup-subtext {
            font-size: 10px;
            opacity: 0.85;
        }
        .wa-mockup-canvas {
            min-height: 300px;
            max-height: 430px;
            overflow-y: auto;
            padding: 12px;
            background-color: #efeae2;
            background-image: radial-gradient(rgba(17, 27, 33, 0.06) 1px, transparent 1px);
            background-size: 16px 16px;
            display: flex;
            flex-direction: column;
        }
        .wa-mockup-day-pill {
            align-self: center;
            background: rgba(255, 255, 255, 0.88);
            color: #54656f;
            font-size: 10px;
            font-weight: 600;
            padding: 3px 10px;
            border-radius: 8px;
            margin-bottom: 10px;
            box-shadow: 0 1px 1px rgba(0, 0, 0, 0.06);
        }
        .wa-mockup-bubble {
            align-self: flex-end;
            max-width: 90%;
            min-width: 140px;
            background: #d9fdd3;
            color: #111b21;
            border-radius: 10px 0 10px 10px;
            padding: 7px 9px 5px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
            word-break: break-word;
            font-size: 13px;
            line-height: 1.45;
        }
        .wa-mockup-bubble code {
            background: rgba(0, 0, 0, 0.07);
            padding: 1px 4px;
            border-radius: 4px;
            font-size: 12px;
            color: #111b21;
        }
        .wa-mockup-time {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 3px;
            font-size: 10px;
            color: #667781;
            margin-top: 3px;
        }
        .wa-mockup-media-box {
            border-radius: 7px;
            overflow: hidden;
            margin-bottom: 6px;
            background: #c8ebc2;
            position: relative;
        }
        .wa-mockup-media-box img,
        .wa-mockup-media-box video {
            width: 100%;
            max-height: 190px;
            object-fit: cover;
            display: block;
        }
        .wa-mockup-gif-pill {
            position: absolute;
            top: 8px;
            left: 8px;
            background: rgba(0, 0, 0, 0.65);
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
        }
        .wa-mockup-doc-card,
        .wa-mockup-loc-card,
        .wa-mockup-audio-card {
            background: rgba(0, 0, 0, 0.05);
            border-radius: 7px;
            padding: 8px 10px;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .wa-mockup-poll-option {
            background: rgba(255, 255, 255, 0.65);
            border-radius: 6px;
            padding: 6px 8px;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12.5px;
        }
        .wa-mockup-poll-circle {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 2px solid #00a884;
            flex-shrink: 0;
        }
        .wa-mockup-footer {
            background: #f0f2f5;
            padding: 7px 10px;
            display: flex;
            align-items: center;
            gap: 8px;
            color: #54656f;
        }
        .wa-mockup-mic {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #00a884;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
@endPushOnce

@pushOnce('script')
    <script>
        window.WaWebPhonePreview = window.WaWebPhonePreview || {
            escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            },
            formatWaText(raw) {
                if (!raw) return '<span class="text-muted fst-italic">Empty message preview...</span>';
                let html = this.escapeHtml(raw);
                html = html.replace(/```([\s\S]*?)```/g, '<code>$1</code>');
                html = html.replace(/\*([^\*\n]+)\*/g, '<strong>$1</strong>');
                html = html.replace(/_([^_\n]+)_/g, '<em>$1</em>');
                html = html.replace(/~([^~\n]+)~/g, '<del>$1</del>');
                html = html.replace(/\n/g, '<br>');
                return html;
            },
            render(previewId, state) {
                const root = document.getElementById(previewId);
                if (!root) return;

                const type = state.type || 'text';
                const meta = state.meta || {};
                const badgeEl = root.querySelector('[data-wa-preview-badge]');
                const bodyEl = root.querySelector('[data-wa-preview-body]');
                if (!bodyEl) return;
                if (badgeEl) badgeEl.textContent = type.toUpperCase();

                let html = '';

                if (type === 'text') {
                    html = this.formatWaText(meta.body || '');
                } else if (type === 'image') {
                    const src = meta.media_url || '';
                    html += '<div class="wa-mockup-media-box">';
                    html += src
                        ? `<img src="${this.escapeHtml(src)}" alt="Preview">`
                        : '<div class="p-4 text-center text-muted fs-12"><i class="las la-image fs-24 d-block"></i>Image preview</div>';
                    html += '</div>';
                    if (meta.caption) html += `<div>${this.formatWaText(meta.caption)}</div>`;
                } else if (type === 'video') {
                    const src = meta.media_url || '';
                    html += '<div class="wa-mockup-media-box">';
                    if (meta.gifPlayback) {
                        html += '<span class="wa-mockup-gif-pill">GIF</span>';
                    }
                    html += src
                        ? `<video src="${this.escapeHtml(src)}" controls muted></video>`
                        : '<div class="p-4 text-center text-muted fs-12"><i class="las la-video fs-24 d-block"></i>Video preview</div>';
                    html += '</div>';
                    if (meta.caption) html += `<div>${this.formatWaText(meta.caption)}</div>`;
                } else if (type === 'audio') {
                    const src = meta.media_url || '';
                    const isPtt = Boolean(meta.ptt);
                    html += `<div class="wa-mockup-audio-card">
                        <span class="wa-mockup-mic"><i class="las ${isPtt ? 'la-microphone' : 'la-music'}"></i></span>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="fw-semibold fs-12">${isPtt ? 'Voice Note (PTT)' : 'Audio Attachment'}</div>
                            ${src ? `<audio src="${this.escapeHtml(src)}" controls style="height:28px;width:100%;margin-top:4px;"></audio>` : '<div class="text-muted fs-11">Select audio file to preview</div>'}
                        </div>
                    </div>`;
                } else if (type === 'document') {
                    const docName = meta.document_name || (meta.media_url ? meta.media_url.split('/').pop() : 'Document.pdf');
                    html += `<div class="wa-mockup-doc-card">
                        <i class="las la-file-alt fs-28 text-danger"></i>
                        <div class="flex-grow-1 overflow-hidden">
                            <div class="fw-semibold fs-12 text-truncate">${this.escapeHtml(docName)}</div>
                            <div class="text-muted fs-11">WhatsApp Document</div>
                        </div>
                    </div>`;
                    if (meta.caption) html += `<div>${this.formatWaText(meta.caption)}</div>`;
                } else if (type === 'location') {
                    const lat = meta.latitude || '0.000000';
                    const lng = meta.longitude || '0.000000';
                    html += `<div class="wa-mockup-loc-card">
                        <i class="las la-map-marker-alt fs-28 text-danger"></i>
                        <div>
                            <div class="fw-semibold fs-12">Shared Location</div>
                            <div class="text-muted fs-11">Lat: ${this.escapeHtml(lat)}<br>Lng: ${this.escapeHtml(lng)}</div>
                        </div>
                    </div>`;
                } else if (type === 'poll') {
                    const q = meta.poll_name || 'Your poll question here?';
                    const opts = Array.isArray(meta.poll_values) && meta.poll_values.length ? meta.poll_values : ['Option 1', 'Option 2'];
                    const maxSel = Number(meta.selectable_count || 1);
                    html += `<div class="fw-semibold mb-1">${this.escapeHtml(q)}</div>`;
                    html += `<div class="text-muted fs-11 mb-1">Select up to ${maxSel} option${maxSel > 1 ? 's' : ''}</div>`;
                    opts.forEach(opt => {
                        html += `<div class="wa-mockup-poll-option">
                            <span class="wa-mockup-poll-circle"></span>
                            <span>${this.escapeHtml(opt)}</span>
                        </div>`;
                    });
                }

                bodyEl.innerHTML = html;
            },
            bootStatic() {
                document.querySelectorAll('.wa-phone-preview-card[data-initial-meta]').forEach(el => {
                    if (el.dataset.waComposerBound === '1') return;
                    let meta = {};
                    try { meta = JSON.parse(el.dataset.initialMeta || '{}'); } catch (e) {}
                    this.render(el.id, { type: el.dataset.initialType || 'text', meta });
                });
            }
        };
        document.addEventListener('DOMContentLoaded', () => window.WaWebPhonePreview.bootStatic());
    </script>
@endPushOnce
