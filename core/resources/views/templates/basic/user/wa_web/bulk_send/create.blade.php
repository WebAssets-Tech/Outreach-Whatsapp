@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Send an instant bulk message with anti-ban random delays.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.bulk_send.index') }}" class="btn btn--dark">
                    <i class="las la-undo"></i> @lang('Back')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="information-wrapper">
                <form action="{{ route('user.wa_web.bulk_send.store') }}" method="POST" enctype="multipart/form-data" class="information-main-form">
                    @csrf
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Batch Title (Optional)')</label>
                                <input type="text" name="title" class="form--control form-two" placeholder="@lang('e.g. Flash Promo')">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Connected Device')</label>
                                <select name="wa_device_id" class="form--control form-two" required>
                                    @foreach ($devices as $device)
                                        <option value="{{ $device->id }}">{{ __($device->title) }} ({{ $device->phone_number }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Target Web Group (Optional)')</label>
                                <select name="wa_web_group_id" class="form--control form-two">
                                    <option value="">@lang('Select a group...')</option>
                                    @foreach ($groups as $g)
                                        <option value="{{ $g->id }}">{{ __($g->name) }} ({{ $g->customers_count }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="label-two">@lang('Min Delay (sec)')</label>
                                <input type="number" name="delay_min_sec" class="form--control form-two" value="3" min="1" max="60" required>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="label-two">@lang('Max Delay (sec)')</label>
                                <input type="number" name="delay_max_sec" class="form--control form-two" value="8" min="1" max="120" required>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Manual Numbers (one per line or comma separated)')</label>
                                <textarea name="numbers" rows="3" class="form--control form-two" placeholder="923001234567, 923011234567"></textarea>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Load Local Template (Optional)')</label>
                                <select id="bulkTemplatePicker" class="form--control form-two">
                                    <option value="">@lang('Choose a template...')</option>
                                    @foreach ($templates as $tpl)
                                        <option value="{{ $tpl->body }}">{{ __($tpl->title) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Message (supports {{name}} and {{phone}})')</label>
                                <textarea name="message" id="bulkMessageBody" rows="5" class="form--control form-two"></textarea>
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
                                <i class="las la-rocket"></i> @lang('Start Instant Bulk Send')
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
            $('#bulkTemplatePicker').on('change', function() {
                if ($(this).val()) $('#bulkMessageBody').val($(this).val());
            });
        })(jQuery);
    </script>
@endpush
