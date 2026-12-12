@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Build prioritized FAQ Question & Answer pairs (with optional rich templates) answered before calling paid AI bots.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" id="openNewQaBtn">
                    <i class="las la-plus"></i> @lang('New Q&A Entry')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="card custom--card mb-4">
                <div class="card-body">
                    <form method="GET" action="{{ route('user.wa_web.qa_replies.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-10">
                            <input type="text" name="search" value="{{ $search }}" class="form--control form-two" placeholder="@lang('Search questions or answers...')">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn--base flex-grow-1"><i class="las la-search"></i> @lang('Filter')</button>
                            @if ($search)
                                <a href="{{ route('user.wa_web.qa_replies.index') }}" class="btn btn--dark"><i class="las la-times"></i></a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Priority')</th>
                            <th>@lang('Customer Question')</th>
                            <th>@lang('Match')</th>
                            <th>@lang('Answer / Template')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($qaReplies as $qa)
                            <tr>
                                <td><span class="badge badge--dark">{{ $qa->priority }}</span></td>
                                <td><strong>{{ __($qa->question) }}</strong></td>
                                <td><span class="badge badge--info">{{ strtoupper($qa->match_type) }}</span></td>
                                <td>
                                    @if ($qa->message_type === 'template' && $qa->template)
                                        <span class="badge badge--primary">{{ __($qa->template->title) }}</span>
                                    @else
                                        {{ strLimit($qa->answer_text, 60) }}
                                    @endif
                                </td>
                                <td>{{ __($qa->device->title ?? __('All Devices')) }}</td>
                                <td>
                                    <form action="{{ route('user.wa_web.qa_replies.toggle', $qa->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="badge border-0 {{ $qa->is_active ? 'badge--success' : 'badge--warning' }}" style="cursor:pointer;">
                                            {{ $qa->is_active ? __('Active') : __('Paused') }}
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <button type="button" class="btn btn--base btn-sm editQaBtn"
                                            data-action="{{ route('user.wa_web.qa_replies.update', $qa->id) }}"
                                            data-question="{{ $qa->question }}"
                                            data-match="{{ $qa->match_type }}"
                                            data-type="{{ $qa->message_type }}"
                                            data-template-id="{{ $qa->template_id ?? '' }}"
                                            data-answer="{{ $qa->answer_text }}"
                                            data-device-id="{{ $qa->wa_device_id ?? '' }}"
                                            data-priority="{{ $qa->priority }}">
                                            <i class="las la-edit"></i>
                                        </button>
                                        <form action="{{ route('user.wa_web.qa_replies.destroy', $qa->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete Q&A entry?')');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn--danger btn-sm"><i class="las la-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($qaReplies->hasPages())
                    <div class="mt-3">{{ paginateLinks($qaReplies) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="qaModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="qaModalTitle">@lang('Add Q&A Knowledge Entry')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form id="qaModalForm" action="{{ route('user.wa_web.qa_replies.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Customer Question / Phrase')*</label>
                            <input type="text" name="question" id="qaQuestionInput" class="form--control form-two" placeholder="@lang('e.g. what are your working hours')" required>
                        </div>
                        <div class="row gy-2">
                            <div class="col-md-4">
                                <div class="form-group"><label class="label-two">@lang('Match')</label>
                                    <select name="match_type" id="qaMatchSelect" class="form--control form-two">
                                        <option value="contains">@lang('Contains')</option>
                                        <option value="exact">@lang('Exact')</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group"><label class="label-two">@lang('Device')</label>
                                    <select name="wa_device_id" id="qaDeviceSelect" class="form--control form-two">
                                        <option value="">@lang('All Devices')</option>
                                        @foreach ($devices as $dev)<option value="{{ $dev->id }}">{{ __($dev->title) }}</option>@endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group"><label class="label-two">@lang('Priority (0-100)')</label>
                                    <input type="number" name="priority" id="qaPriorityInput" min="0" max="100" value="10" class="form--control form-two">
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Reply Type')</label>
                            <select name="message_type" id="qaMsgTypeSelect" class="form--control form-two">
                                <option value="text">@lang('Direct Text Answer')</option>
                                <option value="template">@lang('Linked Local Template')</option>
                            </select>
                        </div>
                        <div class="form-group d-none" id="qaTemplateWrap">
                            <label class="label-two">@lang('Select Template')*</label>
                            <select name="template_id" id="qaTemplateSelect" class="form--control form-two">
                                <option value="">@lang('-- Choose Template --')</option>
                                @foreach ($templates as $tpl)<option value="{{ $tpl->id }}">{{ __($tpl->title) }} [{{ strtoupper($tpl->type) }}]</option>@endforeach
                            </select>
                        </div>
                        <div class="form-group mb-0" id="qaAnswerWrap">
                            <label class="label-two">@lang('Answer Text (supports @{{name}})')*</label>
                            <textarea name="answer_text" id="qaAnswerInput" rows="4" class="form--control form-two"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Entry')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const storeUrl = @json(route('user.wa_web.qa_replies.store'));
            const modalEl = document.getElementById('qaModal');
            const $qaForm = $('#qaModalForm');

            function syncQaType() {
                const isTpl = $qaForm.find('[name="message_type"]').val() === 'template';
                $('#qaTemplateWrap').toggleClass('d-none', !isTpl);
                $('#qaAnswerWrap').toggleClass('d-none', isTpl);
                $qaForm.find('[name="template_id"]').prop('required', isTpl);
                $qaForm.find('[name="answer_text"]').prop('required', !isTpl);
            }
            $qaForm.find('[name="message_type"]').on('change', syncQaType);

            $('#openNewQaBtn').on('click', function() {
                $('#qaModalTitle').text('Add Q&A Knowledge Entry');
                $qaForm.attr('action', storeUrl);
                $qaForm.find('[name="question"]').val('');
                $qaForm.find('[name="match_type"]').val('contains');
                $qaForm.find('[name="wa_device_id"]').val('');
                $qaForm.find('[name="priority"]').val(10);
                $qaForm.find('[name="message_type"]').val('text');
                $qaForm.find('[name="template_id"]').val('');
                $qaForm.find('[name="answer_text"]').val('');
                syncQaType();
                new bootstrap.Modal(modalEl).show();
            });

            $('.editQaBtn').on('click', function() {
                const btn = $(this);
                $('#qaModalTitle').text('Edit Q&A Entry');
                $qaForm.attr('action', btn.data('action'));
                $qaForm.find('[name="question"]').val(btn.data('question'));
                $qaForm.find('[name="match_type"]').val(btn.data('match'));
                $qaForm.find('[name="wa_device_id"]').val(btn.data('device-id') || '');
                $qaForm.find('[name="priority"]').val(btn.data('priority'));
                $qaForm.find('[name="message_type"]').val(btn.data('type'));
                $qaForm.find('[name="template_id"]').val(btn.data('template-id') || '');
                $qaForm.find('[name="answer_text"]').val(btn.data('answer') || '');
                syncQaType();
                new bootstrap.Modal(modalEl).show();
            });
        })(jQuery);
    </script>
@endpush
