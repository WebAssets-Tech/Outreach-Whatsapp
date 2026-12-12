@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Run interactive Q&A conversations between linked devices or inspect background cron execution logs.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <form action="{{ route('user.wa_web.warmer.run_now', $warmer->id) }}" method="POST" class="d-inline">
                        @csrf <button type="submit" class="btn btn--info btn-sm"><i class="las la-bolt"></i> @lang('Trigger Cron Round')</button>
                    </form>
                    <a href="{{ route('user.wa_web.warmer.index') }}" class="btn btn--dark btn-sm"><i class="las la-arrow-left"></i> @lang('Back')</a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="row gy-4">
                <div class="col-lg-5">
                    <div class="card custom--card mb-4">
                        <div class="card-header"><h6 class="mb-0"><i class="las la-comments text--base me-1"></i> @lang('Interactive Q&A Conversation Runner')</h6></div>
                        <div class="card-body">
                            <div class="row gy-2 mb-3">
                                <div class="col-md-6">
                                    <label class="label-two fs-12">@lang('Device A (Sender)')</label>
                                    <select id="qnaDevA" data-wa-el="qna-dev-a" class="form--control form-two">
                                        @foreach ($devices as $dev)
                                            <option value="{{ $dev->id }}">{{ __($dev->title) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="label-two fs-12">@lang('Device B (Responder)')</label>
                                    <select id="qnaDevB" data-wa-el="qna-dev-b" class="form--control form-two">
                                        @foreach ($devices as $idx => $dev)
                                            <option value="{{ $dev->id }}" @selected($idx === 1)>{{ __($dev->title) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="label-two fs-12">@lang('Pause Between Turns (Seconds):') <strong id="qnaDelayVal">4</strong>s</label>
                                    <input type="range" id="qnaDelayRange" data-wa-el="qna-delay-range" class="form-range" min="1" max="20" value="4">
                                </div>
                            </div>

                            <button type="button" id="qnaStartBtn" class="btn btn--base btn-shadow w-100 mb-3" @disabled($devices->count() < 2 || empty($warmer->dataset))>
                                <i class="las la-play"></i> @lang('Run Q&A Pairs Live') ({{ count($warmer->dataset ?? []) }} @lang('pairs'))
                            </button>

                            <div class="border rounded p-2" style="max-height: 220px; overflow-y: auto;" id="qnaLiveFeed">
                                <div class="text-muted fs-12 text-center py-3">@lang('Live Q&A dispatches will appear here...')</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="dashboard-table">
                        <div class="dashboard-table__top"><h6 class="mb-0">@lang('Warm-Up Execution History')</h6></div>
                        <table class="table table--responsive--lg">
                            <thead>
                                <tr>
                                    <th>@lang('Sender') &rarr; @lang('Receiver')</th>
                                    <th>@lang('Message')</th>
                                    <th>@lang('Status')</th>
                                    <th>@lang('Time')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($logs as $log)
                                    <tr>
                                        <td>
                                            <strong>{{ __($log->senderDevice->title ?? '-') }}</strong>
                                            &rarr;
                                            <span>{{ __($log->receiverDevice->title ?? '-') }}</span>
                                        </td>
                                        <td>{{ strLimit($log->message, 60) }}</td>
                                        <td>
                                            <span class="badge {{ $log->status === 'sent' ? 'badge--success' : 'badge--danger' }}">{{ strtoupper($log->status) }}</span>
                                            @if ($log->error_message)
                                                <div class="fs-11 text-danger">{{ $log->error_message }}</div>
                                            @endif
                                        </td>
                                        <td>{{ showDateTime($log->created_at) }}</td>
                                    </tr>
                                @empty
                                    <x-empty_message />
                                @endforelse
                            </tbody>
                        </table>
                        @if ($logs->hasPages())
                            <div class="mt-3">{{ paginateLinks($logs) }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function($) {
            "use strict";
            const dataset = @json($warmer->dataset ?? []);
            const runStepUrl = @json(route('user.wa_web.warmer.run_step', $warmer->id));
            const csrf = @json(csrf_token());

            $('[data-wa-el="qna-delay-range"]').on('input', function() {
                $('#qnaDelayVal').text(this.value);
            });

            const waitMs = ms => new Promise(r => setTimeout(r, ms));

            $('#qnaStartBtn').on('click', async function() {
                const devA = $('[data-wa-el="qna-dev-a"]').val();
                const devB = $('[data-wa-el="qna-dev-b"]').val();
                if (!devA || !devB || devA === devB) {
                    notify('error', 'Choose two different devices.');
                    return;
                }
                const $btn = $(this).prop('disabled', true);
                const feed = $('#qnaLiveFeed').empty();
                const delayMs = parseInt($('[data-wa-el="qna-delay-range"]').val(), 10) * 1000;

                for (let i = 0; i < dataset.length; i++) {
                    const pair = dataset[i];
                    // Question A -> B
                    let res = await $.post(runStepUrl, { _token: csrf, sender_device_id: devA, receiver_device_id: devB, message: pair.question });
                    feed.prepend(`<div class="fs-12 border-bottom py-1"><strong>[${res.log?.time || ''}] A &rarr; B:</strong> ${pair.question}</div>`);
                    await waitMs(delayMs);

                    // Answer B -> A
                    res = await $.post(runStepUrl, { _token: csrf, sender_device_id: devB, receiver_device_id: devA, message: pair.answer });
                    feed.prepend(`<div class="fs-12 border-bottom py-1 text-success"><strong>[${res.log?.time || ''}] B &rarr; A:</strong> ${pair.answer}</div>`);
                    await waitMs(delayMs);
                }

                $btn.prop('disabled', false);
                notify('success', 'Interactive Q&A round completed.');
            });
        })(jQuery);
    </script>
@endpush
