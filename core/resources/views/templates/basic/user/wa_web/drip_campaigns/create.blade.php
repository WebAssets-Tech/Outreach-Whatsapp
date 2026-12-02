@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Build timed follow-up message steps for a target Web Group.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.drip.index') }}" class="btn btn--dark"><i class="las la-undo"></i> @lang('Back')</a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="information-wrapper">
                <form action="{{ route('user.wa_web.drip.store') }}" method="POST" class="information-main-form">
                    @csrf
                    <div class="row gy-3">
                        <div class="col-md-4">
                            <div class="form-group"><label class="label-two">@lang('Campaign Title')</label><input type="text" name="title" class="form--control form-two" required></div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Device')</label>
                                <select name="wa_device_id" class="form--control form-two" required>
                                    @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }}</option> @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Target Group')</label>
                                <select name="wa_web_group_id" class="form--control form-two" required>
                                    @foreach ($groups as $g) <option value="{{ $g->id }}">{{ __($g->name) }} ({{ $g->customers_count }})</option> @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="mb-0">@lang('Sequence Steps')</h6>
                                <button type="button" class="btn btn--info btn-sm" id="addDripStepBtn"><i class="las la-plus"></i> @lang('Add Step')</button>
                            </div>
                            <div id="dripStepsContainer">
                                <div class="card custom--card mb-2 dripStepRow">
                                    <div class="card-body row gy-2">
                                        <div class="col-md-3">
                                            <label class="label-two">@lang('Delay (Hours)')</label>
                                            <input type="number" name="steps[0][delay_hours]" class="form--control form-two" value="0" min="0" required>
                                        </div>
                                        <div class="col-md-9">
                                            <label class="label-two">@lang('Message')</label>
                                            <textarea name="steps[0][message]" rows="2" class="form--control form-two" required></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn--base btn-shadow"><i class="las la-save"></i> @lang('Save Drip Campaign')</button>
                        </div>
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
            let stepIndex = 1;
            $('#addDripStepBtn').on('click', function() {
                const html = `
                    <div class="card custom--card mb-2 dripStepRow">
                        <div class="card-body row gy-2">
                            <div class="col-md-3">
                                <label class="label-two">@lang('Delay (Hours)')</label>
                                <input type="number" name="steps[${stepIndex}][delay_hours]" class="form--control form-two" value="24" min="0" required>
                            </div>
                            <div class="col-md-8">
                                <label class="label-two">@lang('Message')</label>
                                <textarea name="steps[${stepIndex}][message]" rows="2" class="form--control form-two" required></textarea>
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="button" class="btn btn--danger btn-sm removeStepBtn"><i class="las la-trash"></i></button>
                            </div>
                        </div>
                    </div>`;
                $('#dripStepsContainer').append(html);
                stepIndex++;
            });
            $(document).on('click', '.removeStepBtn', function() {
                $(this).closest('.dripStepRow').remove();
            });
        })(jQuery);
    </script>
@endpush
