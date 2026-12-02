@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Configure a scheduled WhatsApp Web campaign to send at your chosen date & time.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark">
                    <i class="las la-undo"></i> @lang('Back')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="information-wrapper">
                <form action="{{ route('user.wa_web.campaigns.store') }}" method="POST" enctype="multipart/form-data" class="information-main-form">
                    @csrf
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Campaign Title')</label>
                                <input type="text" name="title" class="form--control form-two" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Connected Device')</label>
                                <select name="wa_device_id" class="form--control form-two" required>
                                    @foreach ($devices as $dev)
                                        <option value="{{ $dev->id }}">{{ __($dev->title) }} ({{ $dev->phone_number }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Scheduled Date & Time')</label>
                                <input type="datetime-local" name="scheduled_at" class="form--control form-two" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Min Delay (sec)')</label>
                                <input type="number" name="delay_min_sec" class="form--control form-two" value="3" min="1" max="60" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="label-two">@lang('Max Delay (sec)')</label>
                                <input type="number" name="delay_max_sec" class="form--control form-two" value="8" min="1" max="120" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Target Group (Optional)')</label>
                                <select name="wa_web_group_id" class="form--control form-two">
                                    <option value="">@lang('Select group...')</option>
                                    @foreach ($groups as $g)
                                        <option value="{{ $g->id }}">{{ __($g->name) }} ({{ $g->customers_count }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Load Local Template (Optional)')</label>
                                <select id="campaignTemplatePicker" class="form--control form-two">
                                    <option value="">@lang('Choose a template...')</option>
                                    @foreach ($templates as $tpl)
                                        <option value="{{ $tpl->body }}">{{ __($tpl->title) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Additional Phone Numbers (Optional)')</label>
                                <textarea name="numbers" rows="3" class="form--control form-two" placeholder="923001234567, 923011234567"></textarea>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Message Body (supports {{name}} and {{phone}})')</label>
                                <textarea name="message" id="campaignMessageBody" rows="5" class="form--control form-two"></textarea>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Attachment (Optional)')</label>
                                <input type="file" name="media" class="form--control form-two">
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn--base btn-shadow">
                                <i class="las la-calendar-check"></i> @lang('Schedule Campaign')
                            </button>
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
            $('#campaignTemplatePicker').on('change', function() {
                if ($(this).val()) $('#campaignMessageBody').val($(this).val());
            });
        })(jQuery);
    </script>
@endpush
