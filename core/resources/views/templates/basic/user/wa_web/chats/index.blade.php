@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="wa-web-root" id="waWebRoot">
        {{-- Left Column: Chat List --}}
        <div class="wa-web-sidebar">
            <div class="wa-web-sidebar-header">
                <form method="GET" action="{{ route('user.wa_web.chats.index') }}">
                    <select name="device_id" id="waWebDeviceSelect" class="form-select wa-web-device-select" onchange="this.form.submit()">
                        @forelse ($devices as $dev)
                            <option value="{{ $dev->id }}" @selected($deviceId == $dev->id)>
                                {{ __($dev->title) }} ({{ $dev->phone_number ? '+' . $dev->phone_number : $dev->session_id }})
                            </option>
                        @empty
                            <option value="">@lang('No Connected Device')</option>
                        @endforelse
                    </select>
                </form>

                <div class="wa-web-sidebar-actions">
                    @if ($deviceId)
                        <button type="button" class="wa-web-btn-accent flex-fill" data-bs-toggle="modal" data-bs-target="#waWebSyncModal">
                            <i class="las la-sync"></i> @lang('Sync Chats')
                        </button>
                        <button type="button" class="btn btn-sm btn--dark" id="waWebNewChatTrigger" title="@lang('New Conversation')">
                            <i class="las la-plus"></i> @lang('New')
                        </button>
                        <button type="button" class="btn btn-sm btn--danger" id="waWebDeviceLogoutBtn" title="@lang('Logout Device')">
                            <i class="las la-sign-out-alt"></i>
                        </button>
                    @else
                        <a href="{{ route('user.wa_web.devices.index') }}" class="btn btn--base btn-sm w-100">
                            <i class="las la-qrcode"></i> @lang('Connect Device')
                        </a>
                    @endif
                </div>
            </div>

            <div class="wa-web-search">
                <input type="text" id="waWebSearchInput" placeholder="@lang('Search chats or enter phone...')" autocomplete="off">
                <span class="wa-web-search-icon"><i class="las la-search"></i></span>
                <div id="waWebStartSuggestion" class="wa-web-search-suggestion">
                    <i class="las la-comment-dots me-1"></i> @lang('Start chat with') <strong id="waWebSuggestionPhone"></strong>
                </div>
            </div>

            <div class="wa-web-chat-list" id="waWebChatList">
                @forelse ($chats as $chat)
                    @php
                        $displayPhone = \App\Services\WaWeb\MessageParser::formatPhoneDisplay($chat->jid, $chat->phone_number);
                        $displayName  = ($chat->name && $chat->name !== 'Hidden Number') ? $chat->name : $displayPhone;
                        $initial      = strtoupper(mb_substr($displayName, 0, 1));
                    @endphp
                    <div class="wa-web-chat-item {{ ($activeChat && $activeChat->id == $chat->id) ? 'active' : '' }}"
                        data-id="{{ $chat->id }}"
                        data-jid="{{ $chat->jid }}"
                        data-name="{{ $displayName }}"
                        data-phone="{{ $displayPhone }}"
                        data-group="{{ $chat->is_group ? 1 : 0 }}">
                        <div class="wa-web-avatar {{ $chat->is_group ? 'is-group' : '' }}">
                            @if ($chat->profile_picture_url)
                                <img src="{{ $chat->profile_picture_url }}" alt="" onerror="this.remove()">
                            @else
                                {!! $chat->is_group ? '<i class="las la-users"></i>' : e($initial) !!}
                            @endif
                        </div>
                        <div class="wa-web-chat-info">
                            <div class="wa-web-chat-name">
                                @if ($chat->is_group)
                                    <span class="wa-web-group-pill">@lang('Group')</span>
                                @endif
                                <span class="text-truncate">{{ $displayName }}</span>
                            </div>
                            <div class="wa-web-chat-preview">{{ Str::limit($chat->last_message_text ?: $displayPhone, 42) }}</div>
                        </div>
                        <div class="wa-web-chat-meta">
                            <div class="wa-web-chat-time">{{ $chat->last_message_at ? $chat->last_message_at->format('g:i A') : '' }}</div>
                            @if ($chat->unread_count > 0)
                                <span class="wa-web-unread-badge">{{ $chat->unread_count }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-4 text-center text-muted" id="waWebNoChatsNotice">
                        @if (!$deviceId)
                            @lang('Connect a WhatsApp device first to start chatting.')
                        @else
                            @lang('No chats synced yet. Live messages will appear automatically, or click Sync Chats to pull recent chats.')
                        @endif
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Right Column: Conversation --}}
        <div class="wa-web-conversation">
            {{-- Welcome / Start New Conversation State --}}
            <div class="wa-web-welcome {{ $activeChat ? 'd-none' : '' }}" id="waWebWelcomePane">
                <div class="wa-web-welcome-icon">
                    <i class="lab la-whatsapp"></i>
                </div>
                <h5 class="text-white mb-2">@lang('WhatsApp Web Inbox')</h5>
                <p class="text-muted mb-0">@lang('Select a conversation from the left, click Sync Chats to pull your recent chats, or enter a number below to start messaging.')</p>

                @if ($deviceId)
                    <div class="wa-web-start-card">
                        <label class="form-label text-white fw-semibold mb-2">@lang('Start New Conversation')</label>
                        <form id="waWebQuickStartForm" class="no-submit-loader">
                            @csrf
                            <div class="input-group mb-2">
                                <input type="text" id="waWebQuickPhone" class="form-control wa-web-dark-input" placeholder="e.g. 919876543210">
                                <button type="submit" class="btn btn--base">@lang('Open Chat')</button>
                            </div>
                            <small class="text-muted">@lang('Include country code without + (e.g. 91 for India, 92 for Pakistan, 1 for US).')</small>
                        </form>
                    </div>
                @endif
            </div>

            {{-- Active Conversation Panel --}}
            <div class="d-flex flex-column h-100 {{ $activeChat ? '' : 'd-none' }}" id="waWebActivePane">
                <div class="wa-web-conv-header">
                    <button type="button" class="wa-web-icon-btn d-md-none" id="waWebMobileBackBtn" title="@lang('Back')">
                        <i class="las la-arrow-left"></i>
                    </button>
                    <div class="wa-web-avatar wa-web-avatar-sm" id="waWebHeaderAvatar">W</div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="wa-web-conv-name text-truncate" id="waWebActiveName">-</div>
                        <div class="wa-web-conv-sub text-truncate" id="waWebActiveSub">-</div>
                    </div>
                    <div class="wa-web-conv-actions">
                        <div class="dropdown">
                            <button class="btn btn--outline-base btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="las la-history"></i> @lang('Load History')
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item waWebLoadHistBtn" href="javascript:void(0)" data-limit="5">@lang('Last 5 messages')</a></li>
                                <li><a class="dropdown-item waWebLoadHistBtn" href="javascript:void(0)" data-limit="10">@lang('Last 10 messages')</a></li>
                                <li><a class="dropdown-item waWebLoadHistBtn" href="javascript:void(0)" data-limit="20">@lang('Last 20 messages')</a></li>
                                <li><a class="dropdown-item waWebLoadHistBtn" href="javascript:void(0)" data-limit="50">@lang('Last 50 messages')</a></li>
                            </ul>
                        </div>
                        <button type="button" class="btn btn--outline-base btn-sm" id="waWebEditChatBtn" title="@lang('Edit Contact Name / Phone')">
                            <i class="las la-pen"></i>
                        </button>
                        <button type="button" class="btn btn--dark btn-sm" id="waWebMarkReadBtn" title="@lang('Mark as Read')">
                            <i class="las la-check-double"></i>
                        </button>
                        <button type="button" class="btn btn--danger btn-sm" id="waWebDeleteChatBtn" title="@lang('Delete Chat from Software')">
                            <i class="las la-trash"></i>
                        </button>
                    </div>
                </div>

                <div class="wa-web-messages" id="waWebMessagesWrap"></div>

                <div class="wa-web-composer">
                    <div id="waWebAttachMenu" class="wa-web-attach-menu d-none">
                        <button type="button" class="wa-web-attach-item" data-type="document">
                            <i class="las la-file-alt fs-5 text-info"></i>
                            <span>@lang('Document')</span>
                        </button>
                        <button type="button" class="wa-web-attach-item" data-type="media">
                            <i class="las la-image fs-5 text-primary"></i>
                            <span>@lang('Photos & Videos')</span>
                        </button>
                        <button type="button" class="wa-web-attach-item" data-type="audio">
                            <i class="las la-music fs-5 text-warning"></i>
                            <span>@lang('Audio File')</span>
                        </button>
                        <button type="button" class="wa-web-attach-item" data-type="location">
                            <i class="las la-map-marker fs-5 text-danger"></i>
                            <span>@lang('Share Location')</span>
                        </button>
                        <button type="button" class="wa-web-attach-item" data-type="poll">
                            <i class="las la-poll fs-5 text-success"></i>
                            <span>@lang('Create Poll')</span>
                        </button>
                    </div>

                    <input type="file" id="waWebFileDoc" class="d-none" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip">
                    <input type="file" id="waWebFileMedia" class="d-none" accept="image/*,video/*">
                    <input type="file" id="waWebFileAudio" class="d-none" accept="audio/*">

                    @if ($quickReplies->isNotEmpty())
                        <div class="wa-web-quick-bar">
                            <select id="waWebQuickReplySelect" class="form-select form-select-sm wa-web-dark-input">
                                <option value="">@lang('Insert Quick Reply...')</option>
                                @foreach ($quickReplies as $qr)
                                    <option value="{{ $qr->message }}">{{ __($qr->title) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <form id="waWebReplyForm" class="no-submit-loader" enctype="multipart/form-data">
                        @csrf
                        <div class="wa-web-input-row" id="waWebStandardBar">
                            <button type="button" class="wa-web-icon-btn" id="waWebAttachBtn" title="@lang('Attach file')">
                                <i class="las la-paperclip"></i>
                            </button>
                            <textarea id="waWebMsgInput" rows="1" class="wa-web-textarea" placeholder="@lang('Type a message (Enter to send)...')"></textarea>
                            <button type="button" class="wa-web-icon-btn" id="waWebMicBtn" title="@lang('Record voice note')">
                                <i class="las la-microphone"></i>
                            </button>
                            <button type="submit" class="wa-web-send-btn" id="waWebSendBtn" title="@lang('Send')">
                                <i class="las la-paper-plane"></i>
                            </button>
                        </div>
                    </form>

                    <div class="wa-web-recording-bar d-none" id="waWebRecordingBar">
                        <span class="wa-web-rec-dot"></span>
                        <span class="text-danger fw-bold" id="waWebRecTimer">0:00</span>
                        <span class="text-muted flex-grow-1 fs-13">@lang('Recording voice message...')</span>
                        <button type="button" class="btn btn-sm btn--danger" id="waWebCancelRecBtn"><i class="las la-trash"></i></button>
                        <button type="button" class="btn btn-sm btn--base" id="waWebSendRecBtn"><i class="las la-paper-plane"></i> @lang('Send')</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Configurable Sync Chats Modal --}}
    <div class="modal custom--modal fade" id="waWebSyncModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('Sync WhatsApp Chats')</h5>
                        <p class="modal-subtitle">@lang('Choose how many recent chats & previous messages to import.')</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="waWebSyncForm" class="no-submit-loader">
                        @csrf
                        <input type="hidden" name="device_id" value="{{ $deviceId }}">
                        <div class="form-group">
                            <label class="label-two">@lang('Number of Recent Chats to Retrieve')</label>
                            <input type="number" name="chats_limit" id="syncChatsLimitInput" class="form--control form-two"
                                value="{{ $selectedDevice?->sync_chats_limit ?? 5 }}" min="1" max="100" required>
                            <small class="text-muted">@lang('E.g. 3, 5, or 10 most recent conversations (system IDs are automatically excluded).')</small>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input type="hidden" name="skip_existing" value="0">
                            <input class="form-check-input" type="checkbox" id="syncSkipExistingCheck" name="skip_existing" value="1" checked>
                            <label class="form-check-label fw-semibold" for="syncSkipExistingCheck">
                                @lang('Only download new chats not yet in inbox')
                            </label>
                            <div class="small text-muted">@lang('Checked: fetches the next N unsynced chats from WhatsApp. Uncheck to re-sync top N existing chats.')</div>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input type="hidden" name="download_messages" value="0">
                            <input class="form-check-input" type="checkbox" id="syncDownloadMsgsCheck" name="download_messages" value="1"
                                @checked($selectedDevice ? $selectedDevice->sync_download_messages : true)>
                            <label class="form-check-label fw-semibold" for="syncDownloadMsgsCheck">
                                @lang('Download previous messages for each synced chat')
                            </label>
                        </div>
                        <div class="form-group" id="syncMessagesLimitGroup">
                            <label class="label-two">@lang('Previous Messages Per Chat')</label>
                            <input type="number" name="messages_limit" id="syncMessagesLimitInput" class="form--control form-two"
                                value="{{ $selectedDevice?->sync_messages_limit ?? 10 }}" min="1" max="50">
                            <small class="text-muted">@lang('Retrieve the last N messages per conversation (e.g. 5 or 10).')</small>
                        </div>
                        <button type="submit" class="btn btn--base btn-shadow w-100" id="waWebRunSyncBtn">
                            <i class="las la-sync"></i> @lang('Start Sync')
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Attachment Preview Modal --}}
    <div class="modal custom--modal fade" id="waWebAttachModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title" id="waWebAttachModalTitle">@lang('Send Attachment')</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="waWebAttachPreviewBody" class="text-center p-3 border rounded mb-3"></div>
                    <div class="form-group">
                        <label class="label-two">@lang('Caption (Optional)')</label>
                        <input type="text" id="waWebAttachCaption" class="form--control form-two" placeholder="@lang('Add a caption...')">
                    </div>
                    <button type="button" class="btn btn--base btn-shadow w-100" id="waWebConfirmSendAttachBtn">
                        <i class="las la-paper-plane"></i> @lang('Send')
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Edit Contact Name / Phone Modal --}}
    <div class="modal custom--modal fade" id="waWebEditChatModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="modal-header__left">
                        <h5 class="modal-title">@lang('Edit Contact Info')</h5>
                        <p class="modal-subtitle">@lang('Save a display name or attach a phone number for privacy-hidden chats.')</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="waWebEditChatForm" class="no-submit-loader">
                        @csrf
                        <div class="form-group">
                            <label class="label-two">@lang('Display Name')</label>
                            <input type="text" name="name" id="editChatNameInput" class="form--control form-two"
                                maxlength="150" placeholder="@lang('e.g. Ali Client')">
                        </div>
                        <div class="form-group" id="editChatPhoneGroup">
                            <label class="label-two">@lang('Phone Number (Optional)')</label>
                            <input type="text" name="phone_number" id="editChatPhoneInput" class="form--control form-two"
                                maxlength="30" placeholder="e.g. 919876543210">
                            <small class="text-muted">@lang('Include country code without + (leave blank to clear).')</small>
                        </div>
                        <button type="submit" class="btn btn--base btn-shadow w-100" id="waWebSaveEditChatBtn">
                            <i class="las la-save"></i> @lang('Save Contact')
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Location & Poll Quick-Send Modal --}}
    <div class="modal custom--modal fade" id="waWebSpecialSendModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="waWebSpecialModalTitle">@lang('Send Location / Poll')</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="waWebSpecialSendForm" class="no-submit-loader">
                    @csrf
                    <input type="hidden" name="type" id="waWebSpecialTypeInput" value="location">
                    <div class="modal-body">
                        <div id="waChatLocationFields">
                            <div class="row gy-2">
                                <div class="col-6"><label class="label-two">@lang('Latitude')*</label><input type="number" step="any" name="latitude" id="chatLatInput" class="form--control form-two" placeholder="25.204849"></div>
                                <div class="col-6"><label class="label-two">@lang('Longitude')*</label><input type="number" step="any" name="longitude" id="chatLngInput" class="form--control form-two" placeholder="55.270783"></div>
                            </div>
                        </div>
                        <div id="waChatPollFields" class="d-none">
                            <div class="form-group"><label class="label-two">@lang('Poll Question')*</label><input type="text" name="poll_name" id="chatPollNameInput" class="form--control form-two" placeholder="@lang('Ask a question...')"></div>
                            <div class="form-group"><label class="label-two">@lang('Option #1')*</label><input type="text" name="poll_values[]" class="form--control form-two chat-poll-opt"></div>
                            <div class="form-group"><label class="label-two">@lang('Option #2')*</label><input type="text" name="poll_values[]" class="form--control form-two chat-poll-opt"></div>
                            <div class="form-group"><label class="label-two">@lang('Option #3 (Optional)')</label><input type="text" name="poll_values[]" class="form--control form-two chat-poll-opt"></div>
                            <div class="form-group mb-0"><label class="label-two">@lang('Max Selectable')*</label><input type="number" name="selectable_count" value="1" min="1" max="3" class="form--control form-two"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn--base btn-shadow w-100">@lang('Send Now')</button>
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

            const deviceId     = {{ (int) $deviceId }};
            const csrfToken    = "{{ csrf_token() }}";
            const pollUrl      = "{{ route('user.wa_web.chats.poll') }}";
            const syncUrl      = "{{ route('user.wa_web.chats.sync') }}";
            const startUrl     = "{{ route('user.wa_web.chats.start_chat') }}";
            const msgsRoute    = "{{ route('user.wa_web.chats.messages', ':id') }}";
            const sendRoute    = "{{ route('user.wa_web.chats.send', ':id') }}";
            const readRoute    = "{{ route('user.wa_web.chats.read', ':id') }}";
            const histRoute          = "{{ route('user.wa_web.chats.sync_messages', ':id') }}";
            const updateContactRoute = "{{ route('user.wa_web.chats.update_contact', ':id') }}";
            const deleteRoute        = "{{ route('user.wa_web.chats.destroy', ':id') }}";
            const logoutUrl    = "{{ $deviceId ? route('user.wa_web.devices.logout', $deviceId) : '' }}";
            const chatsHomeUrl = "{{ route('user.wa_web.chats.index') }}";

            let activeChatId   = {{ $activeChat ? (int) $activeChat->id : 'null' }};
            let lastMsgId      = 0;
            let lastDayLabel   = null;
            let pollTimer      = null;
            let isIdle         = false;
            let idleTimer      = null;
            let selectedFile   = null;
            let mediaRecorder  = null;
            let audioChunks    = [];
            let recTimer       = null;
            let recSeconds     = 0;
            let recCancelled   = false;

            function escapeHtml(str) {
                return $('<div>').text(str || '').html();
            }

            function linkify(text) {
                return escapeHtml(text)
                    .replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer" class="wa-web-msg-link">$1</a>')
                    .replace(/\n/g, '<br>');
            }

            function tickHtml(status) {
                if (status === 'read')      return '<span class="wa-web-tick read" title="Read">&#10003;&#10003;</span>';
                if (status === 'delivered') return '<span class="wa-web-tick" title="Delivered">&#10003;&#10003;</span>';
                if (status === 'sent')      return '<span class="wa-web-tick" title="Sent">&#10003;</span>';
                if (status === 'failed')    return '<span class="wa-web-tick failed" title="Failed">&#10005;</span>';
                return '<span class="wa-web-tick" title="Pending">&#9201;</span>';
            }

            function buildBubbleHtml(m, showSender) {
                const isOut  = m.direction === 'out';
                const rowCls = isOut ? 'wa-web-msg-row-out' : 'wa-web-msg-row-in';
                const bubCls = isOut ? 'wa-web-bubble-out' : 'wa-web-bubble-in';
                const msgKey = m.whatsapp_message_id || ('local_' + m.id);
                let inner    = '';

                if (showSender && !isOut && m.sender_name) {
                    inner += `<div class="wa-web-sender-label">${escapeHtml(m.sender_name)}</div>`;
                }

                if (m.type === 'image') {
                    inner += `
                        <div class="wa-web-media-wrap">
                            <a href="${m.media_url}" target="_blank">
                                <img src="${m.media_url}" class="wa-web-msg-img" alt="Photo" loading="lazy"
                                    onerror="this.closest('.wa-web-media-wrap').innerHTML='<div class=&quot;text-muted small fst-italic p-2&quot;><i class=&quot;las la-image&quot;></i> Image unavailable</div>'">
                            </a>
                            <a href="${m.media_url}" download class="wa-web-media-dl-btn" title="Download"><i class="las la-download"></i></a>
                        </div>`;
                    if (m.body) inner += `<div>${linkify(m.body)}</div>`;
                } else if (m.type === 'video') {
                    inner += `
                        <div class="wa-web-media-wrap">
                            <video controls preload="metadata" src="${m.media_url}" class="wa-web-msg-video"></video>
                        </div>`;
                    if (m.body) inner += `<div>${linkify(m.body)}</div>`;
                } else if (m.type === 'audio') {
                    inner += `<div><audio controls preload="metadata" src="${m.media_url}" class="wa-web-audio-player"></audio></div>`;
                } else if (m.type === 'document') {
                    const fName = m.file_name || 'Document';
                    const ext   = fName.split('.').pop().toUpperCase();
                    inner += `
                        <a href="${m.media_url}" download="${escapeHtml(fName)}" class="wa-web-doc-card">
                            <i class="las la-file-alt fs-2 text-info"></i>
                            <div class="wa-web-doc-info">
                                <div class="wa-web-doc-title">${escapeHtml(fName)}</div>
                                <div class="wa-web-doc-sub">${escapeHtml(ext)}</div>
                            </div>
                            <i class="las la-arrow-circle-down fs-5"></i>
                        </a>`;
                    if (m.body) inner += `<div>${linkify(m.body)}</div>`;
                } else {
                    inner += `<div>${linkify(m.body || '')}</div>`;
                }

                return `
                    <div class="${rowCls}">
                        <div class="wa-web-bubble ${bubCls}" data-msg-key="${escapeHtml(msgKey)}" data-id="${m.id}">
                            ${inner}
                            <div class="wa-web-msg-meta">
                                <span>${escapeHtml(m.time_label || '')}</span>
                                ${isOut ? tickHtml(m.status) : ''}
                            </div>
                        </div>
                    </div>`;
            }

            function renderAllMessages(messages, isGroup) {
                const $wrap = $('#waWebMessagesWrap').empty();
                lastMsgId    = 0;
                lastDayLabel = null;

                messages.forEach(function(m) {
                    if (m.day_label && m.day_label !== lastDayLabel) {
                        lastDayLabel = m.day_label;
                        $wrap.append(`<div class="wa-web-day-divider"><span>${escapeHtml(m.day_label)}</span></div>`);
                    }
                    $wrap.append(buildBubbleHtml(m, isGroup));
                    lastMsgId = Math.max(lastMsgId, parseInt(m.id) || 0);
                });

                $wrap.scrollTop($wrap[0].scrollHeight);
            }

            function appendMessages(messages, isGroup) {
                if (!messages || !messages.length) return;
                const $wrap = $('#waWebMessagesWrap');
                const nearBottom = ($wrap[0].scrollHeight - $wrap.scrollTop() - $wrap[0].clientHeight) < 140;

                messages.forEach(function(m) {
                    const key = m.whatsapp_message_id || ('local_' + m.id);
                    if ($wrap.find(`[data-msg-key="${CSS.escape(key)}"]`).length === 0) {
                        if (m.day_label && m.day_label !== lastDayLabel) {
                            lastDayLabel = m.day_label;
                            $wrap.append(`<div class="wa-web-day-divider"><span>${escapeHtml(m.day_label)}</span></div>`);
                        }
                        $wrap.append(buildBubbleHtml(m, isGroup));
                    }
                    lastMsgId = Math.max(lastMsgId, parseInt(m.id) || 0);
                });

                if (nearBottom) {
                    $wrap.scrollTop($wrap[0].scrollHeight);
                }
            }

            function syncSidebar(chats) {
                const $list = $('#waWebChatList');
                if (!chats || !chats.length) return;
                $('#waWebNoChatsNotice').remove();

                chats.forEach(function(c) {
                    let $item = $list.find(`.wa-web-chat-item[data-id="${c.id}"]`);
                    const initial   = (c.name || '?').charAt(0).toUpperCase();
                    const avatarHtml = c.profile_picture_url
                        ? `<img src="${escapeHtml(c.profile_picture_url)}" alt="" onerror="this.remove()">`
                        : (c.is_group ? '<i class="las la-users"></i>' : escapeHtml(initial));
                    const badgeHtml  = c.unread_count > 0 ? `<span class="wa-web-unread-badge">${c.unread_count}</span>` : '';
                    const groupPill  = c.is_group ? `<span class="wa-web-group-pill">@lang('Group')</span>` : '';

                    if ($item.length === 0) {
                        $item = $(`
                            <div class="wa-web-chat-item" data-id="${c.id}" data-jid="${escapeHtml(c.jid)}"
                                data-name="${escapeHtml(c.name)}" data-phone="${escapeHtml(c.phone_number)}" data-group="${c.is_group ? 1 : 0}">
                                <div class="wa-web-avatar ${c.is_group ? 'is-group' : ''}">${avatarHtml}</div>
                                <div class="wa-web-chat-info">
                                    <div class="wa-web-chat-name">${groupPill}<span class="text-truncate">${escapeHtml(c.name)}</span></div>
                                    <div class="wa-web-chat-preview">${escapeHtml(c.last_message_text || c.phone_number)}</div>
                                </div>
                                <div class="wa-web-chat-meta">
                                    <div class="wa-web-chat-time">${escapeHtml(c.last_time || '')}</div>
                                    ${badgeHtml}
                                </div>
                            </div>`);
                    } else {
                        $item.data('name', c.name).data('phone', c.phone_number);
                        $item.find('.wa-web-chat-name span.text-truncate').text(c.name);
                        $item.find('.wa-web-chat-preview').text(c.last_message_text || c.phone_number);
                        $item.find('.wa-web-chat-time').text(c.last_time || '');
                        if (!c.profile_picture_url && !c.is_group) {
                            $item.find('.wa-web-avatar').text(initial);
                        }
                        const $meta = $item.find('.wa-web-chat-meta');
                        $meta.find('.wa-web-unread-badge').remove();
                        if (badgeHtml && activeChatId != c.id) {
                            $meta.append(badgeHtml);
                        }
                    }

                    $item.toggleClass('active', activeChatId == c.id);
                    $list.append($item);
                });
            }

            function openConversation(chatId, meta) {
                activeChatId = chatId;
                const isGroup = meta?.group == 1 || meta?.is_group;
                $('#waWebRoot').addClass('has-active-chat');
                $('#waWebWelcomePane').addClass('d-none');
                $('#waWebActivePane').removeClass('d-none');

                $('#waWebActiveName').text(meta?.name || '-');
                $('#waWebActiveSub').text(meta?.phone || '-');
                $('#waWebHeaderAvatar').html(isGroup ? '<i class="las la-users"></i>' : escapeHtml((meta?.name || '?').charAt(0).toUpperCase()));

                $('.wa-web-chat-item').removeClass('active');
                $(`.wa-web-chat-item[data-id="${chatId}"]`).addClass('active').find('.wa-web-unread-badge').remove();

                $.get(msgsRoute.replace(':id', chatId), function(res) {
                    if (res.chat) {
                        $('#waWebActiveName').text(res.chat.name);
                        $('#waWebActiveSub').text(res.chat.phone_number);
                    }
                    renderAllMessages(res.messages || [], isGroup);
                });
            }

            function schedulePoll() {
                clearTimeout(pollTimer);
                if (!deviceId) return;
                pollTimer = setTimeout(runPoll, isIdle ? 15000 : 2500);
            }

            function runPoll() {
                if (!deviceId) return;
                $.get(pollUrl, {
                    device_id: deviceId,
                    chat_id: activeChatId || 0,
                    last_id: lastMsgId
                }).done(function(res) {
                    if (res.disconnected) {
                        clearTimeout(pollTimer);
                        window.location.href = chatsHomeUrl;
                        return;
                    }
                    if (res.chats) syncSidebar(res.chats);

                    if (activeChatId && res.messages && res.messages.length) {
                        const isGroup = $(`.wa-web-chat-item[data-id="${activeChatId}"]`).data('group') == 1;
                        appendMessages(res.messages, isGroup);
                    }

                    if (res.status_updates && res.status_updates.length) {
                        res.status_updates.forEach(function(su) {
                            const $b = $(`[data-msg-key="${CSS.escape(su.whatsapp_message_id)}"]`);
                            if ($b.length) {
                                $b.find('.wa-web-tick').replaceWith(tickHtml(su.status));
                            }
                        });
                    }
                }).always(schedulePoll);
            }

            $('#waWebDeviceLogoutBtn').on('click', function() {
                if (!logoutUrl || !confirm("@lang('Log out and unlink this WhatsApp device from OutReach?')")) return;
                const $btn = $(this);
                $btn.prop('disabled', true);
                $.post(logoutUrl, { _token: csrfToken })
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Failed to log out');
                            $btn.prop('disabled', false);
                            return;
                        }
                        notify('success', res.message?.[0] || 'Device logged out');
                        setTimeout(() => { window.location.href = chatsHomeUrl; }, 400);
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Logout request failed');
                        $btn.prop('disabled', false);
                    });
            });

            // Click chat item
            $(document).on('click', '.wa-web-chat-item', function() {
                openConversation($(this).data('id'), {
                    name: $(this).data('name'),
                    phone: $(this).data('phone'),
                    group: $(this).data('group')
                });
            });

            // Mobile back button
            $('#waWebMobileBackBtn').on('click', function() {
                activeChatId = null;
                $('#waWebRoot').removeClass('has-active-chat');
                $('#waWebActivePane').addClass('d-none');
                $('#waWebWelcomePane').removeClass('d-none');
            });

            // Search + Start Chat Suggestion
            $('#waWebSearchInput').on('input', function() {
                const q = $(this).val().trim();
                const qLow = q.toLowerCase();
                $('.wa-web-chat-item').each(function() {
                    const name  = String($(this).data('name') || '').toLowerCase();
                    const phone = String($(this).data('phone') || '').toLowerCase();
                    $(this).toggle(!q || name.includes(qLow) || phone.includes(qLow));
                });

                const digits = q.replace(/\D/g, '');
                if (digits.length >= 7 && digits.length <= 15) {
                    $('#waWebSuggestionPhone').text('+' + digits);
                    $('#waWebStartSuggestion').show();
                } else {
                    $('#waWebStartSuggestion').hide();
                }
            });

            function startPhoneChat(rawPhone) {
                if (!deviceId) {
                    notify('error', "@lang('Connect a device first')");
                    return;
                }
                $.post(startUrl, { _token: csrfToken, device_id: deviceId, phone: rawPhone })
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Invalid number');
                            return;
                        }
                        if (res.data?.chat) {
                            syncSidebar([res.data.chat]);
                            openConversation(res.data.chat.id, res.data.chat);
                            $('#waWebSearchInput').val('');
                            $('#waWebStartSuggestion').hide();
                            $('#waWebQuickPhone').val('');
                        }
                    });
            }

            $('#waWebStartSuggestion').on('click', function() {
                startPhoneChat($('#waWebSearchInput').val());
            });

            $('#waWebNewChatTrigger').on('click', function() {
                activeChatId = null;
                $('#waWebRoot').removeClass('has-active-chat');
                $('#waWebActivePane').addClass('d-none');
                $('#waWebWelcomePane').removeClass('d-none');
                $('#waWebQuickPhone').focus();
            });

            $('#waWebQuickStartForm').on('submit', function(e) {
                e.preventDefault();
                startPhoneChat($('#waWebQuickPhone').val());
            });

            // Sync Modal controls
            $('#syncDownloadMsgsCheck').on('change', function() {
                $('#syncMessagesLimitGroup').toggleClass('d-none', !$(this).is(':checked'));
            }).trigger('change');

            $('#waWebSyncForm').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#waWebRunSyncBtn');
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + "@lang('Syncing...')");

                $.post(syncUrl, $(this).serialize())
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Sync failed');
                            return;
                        }
                        notify('success', res.message?.[0] || 'Chats synced');
                        if (res.data?.chat_list) {
                            syncSidebar(res.data.chat_list);
                        }
                        if (activeChatId) {
                            const isGrp = $(`.wa-web-chat-item[data-id="${activeChatId}"]`).data('group') == 1;
                            $.get(msgsRoute.replace(':id', activeChatId), function(mRes) {
                                renderAllMessages(mRes.messages || [], isGrp);
                            });
                        }
                        $('#waWebSyncModal').modal('hide');
                        runPoll();
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Sync request failed');
                    })
                    .always(function() {
                        $btn.prop('disabled', false).html(orig);
                    });
            });

            // Per-chat Load Previous Messages
            $(document).on('click', '.waWebLoadHistBtn', function() {
                if (!activeChatId) return;
                const limit = $(this).data('limit') || 10;
                const url   = histRoute.replace(':id', activeChatId);
                $.post(url, { _token: csrfToken, limit: limit })
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Failed to load history');
                            return;
                        }
                        notify('success', res.message?.[0] || 'Loaded history');
                        const isGroup = $(`.wa-web-chat-item[data-id="${activeChatId}"]`).data('group') == 1;
                        renderAllMessages(res.data?.messages || [], isGroup);
                        runPoll();
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Failed to load history');
                    });
            });

            // Send Text Message (Optimistic + Enter key)
            function sendTextMessage() {
                if (!activeChatId) return;
                const text = $('#waWebMsgInput').val().trim();
                if (!text) return;

                $('#waWebMsgInput').val('').css('height', 'auto');
                const $wrap  = $('#waWebMessagesWrap');
                const tempId = 'temp_' + Date.now();
                const isGrp  = $(`.wa-web-chat-item[data-id="${activeChatId}"]`).data('group') == 1;

                $wrap.append(buildBubbleHtml({
                    id: 0,
                    whatsapp_message_id: tempId,
                    direction: 'out',
                    type: 'text',
                    body: text,
                    status: 'pending',
                    time_label: new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
                }, isGrp));
                $wrap.scrollTop($wrap[0].scrollHeight);

                $.post(sendRoute.replace(':id', activeChatId), { _token: csrfToken, message: text })
                    .done(function(res) {
                        const $b = $wrap.find(`[data-msg-key="${tempId}"]`);
                        if (res.status === 'error') {
                            $b.find('.wa-web-tick').replaceWith(tickHtml('failed'));
                            notify('error', res.message?.[0] || 'Failed to send');
                            return;
                        }
                        const msg = res.data?.message;
                        if (msg) {
                            if (msg.whatsapp_message_id) $b.attr('data-msg-key', msg.whatsapp_message_id);
                            $b.find('.wa-web-tick').replaceWith(tickHtml(msg.status || 'sent'));
                            lastMsgId = Math.max(lastMsgId, parseInt(msg.id) || 0);
                        }
                        runPoll();
                    })
                    .fail(function(xhr) {
                        $wrap.find(`[data-msg-key="${tempId}"]`).find('.wa-web-tick').replaceWith(tickHtml('failed'));
                        notify('error', xhr.responseJSON?.message?.[0] || 'Failed to send');
                    });
            }

            $('#waWebReplyForm').on('submit', function(e) {
                e.preventDefault();
                sendTextMessage();
            });

            $('#waWebMsgInput').on('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    sendTextMessage();
                }
            }).on('input', function() {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 120) + 'px';
            }).on('paste', function(e) {
                const items = (e.originalEvent.clipboardData || e.clipboardData)?.items || [];
                for (const it of items) {
                    if (it.kind === 'file') {
                        const file = it.getAsFile();
                        if (file) {
                            e.preventDefault();
                            openAttachmentModal(file);
                            break;
                        }
                    }
                }
            });

            $('#waWebQuickReplySelect').on('change', function() {
                const val = $(this).val();
                if (val) {
                    $('#waWebMsgInput').val(val).trigger('input').focus();
                    $(this).val('');
                }
            });

            // Attachment menu & modal
            $('#waWebAttachBtn').on('click', function(e) {
                e.stopPropagation();
                $('#waWebAttachMenu').toggleClass('d-none');
            });
            $(document).on('click', function(e) {
                if (!$(e.target).closest('#waWebAttachMenu, #waWebAttachBtn').length) {
                    $('#waWebAttachMenu').addClass('d-none');
                }
            });
            $('.wa-web-attach-item').on('click', function() {
                $('#waWebAttachMenu').addClass('d-none');
                const t = $(this).data('type');
                if (t === 'document') $('#waWebFileDoc').click();
                else if (t === 'media') $('#waWebFileMedia').click();
                else if (t === 'audio') $('#waWebFileAudio').click();
                else if (t === 'location' || t === 'poll') {
                    $('#waWebSpecialSendForm').find('[name="type"]').val(t);
                    $('#waWebSpecialModalTitle').text(t === 'location' ? "@lang('Share Location Pin')" : "@lang('Create Interactive Poll')");
                    $('#waChatLocationFields').toggleClass('d-none', t !== 'location');
                    $('#waChatPollFields').toggleClass('d-none', t !== 'poll');
                    new bootstrap.Modal(document.getElementById('waWebSpecialSendModal')).show();
                }
            });

            $('#waWebSpecialSendForm').on('submit', function(e) {
                e.preventDefault();
                if (!activeChatId) return;
                $.post(sendRoute.replace(':id', activeChatId), $(this).serialize())
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Failed to send');
                            return;
                        }
                        bootstrap.Modal.getInstance(document.getElementById('waWebSpecialSendModal'))?.hide();
                        runPoll();
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Failed to send');
                    });
            });

            function openAttachmentModal(file) {
                selectedFile = file;
                const $preview = $('#waWebAttachPreviewBody').empty();
                $('#waWebAttachCaption').val('');

                if (file.type.startsWith('image/')) {
                    $('#waWebAttachModalTitle').text("@lang('Send Image')");
                    const reader = new FileReader();
                    reader.onload = (ev) => $preview.html(`<img src="${ev.target.result}" class="img-fluid rounded wa-web-modal-preview">`);
                    reader.readAsDataURL(file);
                } else {
                    $('#waWebAttachModalTitle').text("@lang('Send File')");
                    $preview.html(`<i class="las la-file-alt fs-1 text-info"></i><div class="mt-2 fw-semibold">${escapeHtml(file.name)}</div><small class="text-muted">${(file.size / 1024).toFixed(1)} KB</small>`);
                }
                $('#waWebAttachModal').modal('show');
            }

            $('#waWebFileDoc, #waWebFileMedia, #waWebFileAudio').on('change', function() {
                if (this.files?.[0]) {
                    openAttachmentModal(this.files[0]);
                    this.value = '';
                }
            });

            $('#waWebConfirmSendAttachBtn').on('click', function() {
                if (!activeChatId || !selectedFile) return;
                const $btn = $(this);
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + "@lang('Uploading...')");

                const fd = new FormData();
                fd.append('_token', csrfToken);
                fd.append('media', selectedFile);
                fd.append('message', $('#waWebAttachCaption').val().trim());

                $.ajax({
                    url: sendRoute.replace(':id', activeChatId),
                    method: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    success: function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Upload failed');
                            return;
                        }
                        $('#waWebAttachModal').modal('hide');
                        const isGrp = $(`.wa-web-chat-item[data-id="${activeChatId}"]`).data('group') == 1;
                        if (res.data?.message) appendMessages([res.data.message], isGrp);
                        runPoll();
                    },
                    error: function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Media upload failed');
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html(orig);
                        selectedFile = null;
                    }
                });
            });

            // Voice Note Recording
            $('#waWebMicBtn').on('click', async function() {
                if (!activeChatId || !navigator.mediaDevices?.getUserMedia) {
                    notify('error', "@lang('Microphone access not supported in this browser')");
                    return;
                }
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    audioChunks  = [];
                    recCancelled = false;
                    recSeconds   = 0;

                    let mime = MediaRecorder.isTypeSupported('audio/webm;codecs=opus') ? 'audio/webm;codecs=opus' : '';
                    mediaRecorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = (e) => e.data?.size && audioChunks.push(e.data);
                    mediaRecorder.onstop = function() {
                        stream.getTracks().forEach(t => t.stop());
                        if (recCancelled || !audioChunks.length) return;
                        const blob = new Blob(audioChunks, { type: mediaRecorder.mimeType || 'audio/webm' });
                        const file = new File([blob], `voice_${Date.now()}.webm`, { type: blob.type });
                        const fd   = new FormData();
                        fd.append('_token', csrfToken);
                        fd.append('media', file);
                        fd.append('is_voice_note', '1');

                        $.ajax({
                            url: sendRoute.replace(':id', activeChatId),
                            method: 'POST',
                            data: fd,
                            processData: false,
                            contentType: false,
                            success: function(res) {
                                if (res.data?.message) {
                                    const isGrp = $(`.wa-web-chat-item[data-id="${activeChatId}"]`).data('group') == 1;
                                    appendMessages([res.data.message], isGrp);
                                }
                                runPoll();
                            }
                        });
                    };

                    mediaRecorder.start(250);
                    $('#waWebStandardBar').addClass('d-none');
                    $('#waWebRecordingBar').removeClass('d-none');
                    $('#waWebRecTimer').text('0:00');
                    recTimer = setInterval(function() {
                        recSeconds++;
                        const m = Math.floor(recSeconds / 60), s = recSeconds % 60;
                        $('#waWebRecTimer').text(`${m}:${s < 10 ? '0' : ''}${s}`);
                    }, 1000);
                } catch (err) {
                    notify('error', "@lang('Could not access microphone')");
                }
            });

            function stopVoiceUi() {
                clearInterval(recTimer);
                $('#waWebRecordingBar').addClass('d-none');
                $('#waWebStandardBar').removeClass('d-none');
            }

            $('#waWebCancelRecBtn').on('click', function() {
                recCancelled = true;
                if (mediaRecorder && mediaRecorder.state !== 'inactive') mediaRecorder.stop();
                stopVoiceUi();
            });

            $('#waWebSendRecBtn').on('click', function() {
                recCancelled = false;
                if (mediaRecorder && mediaRecorder.state !== 'inactive') mediaRecorder.stop();
                stopVoiceUi();
            });

            // Edit Contact Name / Phone
            $('#waWebEditChatBtn').on('click', function() {
                if (!activeChatId) return;
                const $item   = $(`.wa-web-chat-item[data-id="${activeChatId}"]`);
                const isGroup = $item.data('group') == 1;
                const curName = $('#waWebActiveName').text().trim();
                const curSub  = $('#waWebActiveSub').text().trim();

                $('#editChatNameInput').val(curName.startsWith('WhatsApp User #') ? '' : curName);
                $('#editChatPhoneGroup').toggleClass('d-none', isGroup);
                $('#editChatPhoneInput').val(curSub.startsWith('+') ? curSub.replace(/\D/g, '') : '');
                $('#waWebEditChatModal').modal('show');
            });

            $('#waWebEditChatForm').on('submit', function(e) {
                e.preventDefault();
                if (!activeChatId) return;
                const $btn = $('#waWebSaveEditChatBtn');
                const orig = $btn.html();
                $btn.prop('disabled', true).html('<i class="las la-spinner la-spin"></i> ' + "@lang('Saving...')");

                $.post(updateContactRoute.replace(':id', activeChatId), $(this).serialize())
                    .done(function(res) {
                        if (res.status === 'error') {
                            notify('error', res.message?.[0] || 'Failed to update contact');
                            return;
                        }
                        const chat = res.data?.chat;
                        if (chat) {
                            syncSidebar([chat]);
                            $('#waWebActiveName').text(chat.name);
                            $('#waWebActiveSub').text(chat.phone_number);
                            if (!chat.is_group) {
                                $('#waWebHeaderAvatar').text((chat.name || '?').charAt(0).toUpperCase());
                            }
                        }
                        notify('success', res.message?.[0] || 'Contact updated');
                        $('#waWebEditChatModal').modal('hide');
                    })
                    .fail(function(xhr) {
                        notify('error', xhr.responseJSON?.message?.[0] || 'Update request failed');
                    })
                    .always(function() {
                        $btn.prop('disabled', false).html(orig);
                    });
            });

            // Mark Read & Delete Chat
            $('#waWebMarkReadBtn').on('click', function() {
                if (!activeChatId) return;
                $.post(readRoute.replace(':id', activeChatId), { _token: csrfToken }, function() {
                    notify('success', "@lang('Marked as read')");
                });
            });

            $('#waWebDeleteChatBtn').on('click', function() {
                if (!activeChatId || !confirm("@lang('Delete this conversation and its history from OutReach? (WhatsApp mobile messages stay intact)')")) return;
                const targetId = activeChatId;
                $.ajax({
                    url: deleteRoute.replace(':id', targetId),
                    method: 'DELETE',
                    data: { _token: csrfToken },
                    success: function() {
                        $(`.wa-web-chat-item[data-id="${targetId}"]`).remove();
                        activeChatId = null;
                        $('#waWebActivePane').addClass('d-none');
                        $('#waWebWelcomePane').removeClass('d-none');
                        $('#waWebRoot').removeClass('has-active-chat');
                        notify('success', "@lang('Conversation deleted')");
                    }
                });
            });

            // Idle throttling + startup
            function resetIdle() {
                isIdle = false;
                clearTimeout(idleTimer);
                idleTimer = setTimeout(() => { isIdle = true; }, 60000);
            }
            $(document).on('mousemove keydown', resetIdle);
            $(window).on('blur', () => { isIdle = true; }).on('focus', () => { isIdle = false; runPoll(); });

            if (activeChatId) {
                const $el = $(`.wa-web-chat-item[data-id="${activeChatId}"]`);
                openConversation(activeChatId, { name: $el.data('name'), phone: $el.data('phone'), group: $el.data('group') });
            }
            schedulePoll();
        })(jQuery);
    </script>
@endpush

@push('style')
    <style>
        .wa-web-sidebar-actions .wa-web-btn-accent {
            background: #00a884 !important;
            color: #ffffff !important;
            border: 1px solid #00a884 !important;
            font-weight: 600;
        }
        .wa-web-sidebar-actions .wa-web-btn-accent:hover {
            background: #029676 !important;
        }
        #waWebNewChatTrigger,
        .wa-web-conv-actions .btn--outline-base,
        .wa-web-conv-actions .btn--dark {
            background: #2a3942 !important;
            color: #e9edef !important;
            border: 1px solid #3b4a54 !important;
        }
        #waWebNewChatTrigger:hover,
        .wa-web-conv-actions .btn--outline-base:hover,
        .wa-web-conv-actions .btn--dark:hover {
            background: #374954 !important;
            color: #ffffff !important;
        }
    </style>
@endpush
