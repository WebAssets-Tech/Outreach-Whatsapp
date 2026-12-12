@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Exchange automated warm-up messages & live Q&A conversations between 2 or more linked devices.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" id="openNewWarmerBtn">
                    <i class="las la-plus"></i> @lang('New Warmer')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Interval')</th>
                            <th>@lang('Sent / Daily Limit')</th>
                            <th>@lang('Q&A / Logs')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($warmers as $warmer)
                            @php
                                $datasetText = collect($warmer->dataset ?? [])->map(fn ($r) => ($r['question'] ?? '') . ' | ' . ($r['answer'] ?? ''))->implode("\n");
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('user.wa_web.warmer.show', $warmer->id) }}" class="fw-semibold text-decoration-none">
                                        {{ __($warmer->title) }}
                                    </a>
                                </td>
                                <td>{{ $warmer->interval_minutes }} @lang('min')</td>
                                <td>{{ $warmer->sent_today }} / {{ $warmer->daily_limit }}</td>
                                <td>
                                    <span class="badge badge--dark">{{ count($warmer->dataset ?? []) }} Q&A</span>
                                    <span class="badge badge--info">{{ $warmer->logs_count }} logs</span>
                                </td>
                                <td>
                                    @if ($warmer->is_active)
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Paused')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <a href="{{ route('user.wa_web.warmer.show', $warmer->id) }}" class="btn btn--info btn-sm">
                                            <i class="las la-comments"></i> @lang('Studio & Logs')
                                        </a>
                                        <button type="button" class="btn btn--base btn-sm editWarmerBtn"
                                            data-action="{{ route('user.wa_web.warmer.update', $warmer->id) }}"
                                            data-title="{{ $warmer->title }}"
                                            data-devices='@json($warmer->device_ids ?? [])'
                                            data-interval="{{ $warmer->interval_minutes }}"
                                            data-limit="{{ $warmer->daily_limit }}"
                                            data-messages="{{ implode("\n", $warmer->messages_json ?? []) }}"
                                            data-dataset="{{ $datasetText }}">
                                            <i class="las la-edit"></i>
                                        </button>
                                        <form action="{{ route('user.wa_web.warmer.run_now', $warmer->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--outline-base btn-sm">@lang('Run Now')</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.warmer.toggle', $warmer->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $warmer->is_active ? __('Pause') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.warmer.destroy', $warmer->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete this warmer schedule?')');">
                                            @csrf @method('DELETE') <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($warmers->hasPages())
                    <div class="mt-3">{{ paginateLinks($warmers) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="warmerModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="warmerModalTitle">@lang('Create Number Warmer')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form id="warmerModalForm" action="{{ route('user.wa_web.warmer.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Title')*</label><input type="text" name="title" id="wrmTitle" class="form--control form-two" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Select 2+ Connected Devices')*</label>
                            <select name="device_ids[]" id="wrmDevices" class="form--control form-two" multiple size="3" required>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option> @endforeach
                            </select>
                        </div>
                        <div class="row gy-2">
                            <div class="col-md-6"><div class="form-group"><label class="label-two">@lang('Interval (Minutes)')*</label><input type="number" name="interval_minutes" id="wrmInterval" class="form--control form-two" value="30" min="1" required></div></div>
                            <div class="col-md-6"><div class="form-group"><label class="label-two">@lang('Daily Limit')*</label><input type="number" name="daily_limit" id="wrmLimit" class="form--control form-two" value="20" min="1" required></div></div>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Warm-up Messages (one per line)')</label>
                            <textarea name="messages_text" id="wrmMessages" rows="3" class="form--control form-two">Hey, how is it going?
All good here! How about you?
Just checking in for today's update.</textarea>
                        </div>
                        <div class="form-group mb-0">
                            <label class="label-two">@lang('Interactive Q&A Pairs (Question | Answer per line - Optional)')</label>
                            <textarea name="dataset_text" id="wrmDataset" rows="3" class="form--control form-two" placeholder="How is business today? | Doing great thanks, picking up orders!&#10;Ready for the afternoon sync? | Yes, joining in 5 minutes."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Warmer')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const storeUrl = @json(route('user.wa_web.warmer.store'));
            const modalEl = document.getElementById('warmerModal');
            const $wrmForm = $('#warmerModalForm');

            $('#openNewWarmerBtn').on('click', function() {
                $('#warmerModalTitle').text('Create Number Warmer');
                $wrmForm.attr('action', storeUrl);
                $wrmForm.find('[name="title"]').val('');
                $wrmForm.find('[name="interval_minutes"]').val(30);
                $wrmForm.find('[name="daily_limit"]').val(20);
                $wrmForm.find('[name="dataset_text"]').val('');
                new bootstrap.Modal(modalEl).show();
            });

            $('.editWarmerBtn').on('click', function() {
                const btn = $(this);
                $('#warmerModalTitle').text('Edit Number Warmer');
                $wrmForm.attr('action', btn.data('action'));
                $wrmForm.find('[name="title"]').val(btn.data('title'));
                $wrmForm.find('[name="interval_minutes"]').val(btn.data('interval'));
                $wrmForm.find('[name="daily_limit"]').val(btn.data('limit'));
                $wrmForm.find('[name="messages_text"]').val(btn.data('messages') || '');
                $wrmForm.find('[name="dataset_text"]').val(btn.data('dataset') || '');
                const ids = (btn.data('devices') || []).map(String);
                $wrmForm.find('[name="device_ids[]"] option').each(function() {
                    $(this).prop('selected', ids.includes(String(this.value)));
                });
                new bootstrap.Modal(modalEl).show();
            });
        })(jQuery);
    </script>
@endpush
