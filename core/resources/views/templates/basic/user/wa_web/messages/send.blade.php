@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Send an immediate single message through any connected QR WhatsApp device.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.bulk_send.create') }}" class="btn btn--info btn-shadow">
                    <i class="las la-rocket"></i> @lang('Switch to Bulk Send')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="information-wrapper">
                <form action="{{ route('user.wa_web.send_message.store') }}" method="POST" enctype="multipart/form-data" class="information-main-form">
                    @csrf
                    <div class="row gy-3">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Connected Device')</label>
                                <select name="wa_device_id" class="form--control form-two" required>
                                    @forelse ($devices as $device)
                                        <option value="{{ $device->id }}">{{ __($device->title) }} ({{ $device->phone_number }})</option>
                                    @empty
                                        <option value="">@lang('No connected device found')</option>
                                    @endforelse
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Pick from Web Audience (Optional)')</label>
                                <select id="customerPicker" class="form--control form-two select2">
                                    <option value="">@lang('Select a contact...')</option>
                                    @foreach ($customers as $c)
                                        <option value="{{ $c->phone }}">{{ __($c->name) }} ({{ $c->phone }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Recipient Phone Number (with country code)')</label>
                                <input type="text" name="phone" id="recipientPhoneInput" class="form--control form-two" placeholder="e.g. 923001234567" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="label-two">@lang('Load Local Template (Optional)')</label>
                                <select id="templatePicker" class="form--control form-two">
                                    <option value="">@lang('Choose a template...')</option>
                                    @foreach ($templates as $tpl)
                                        <option value="{{ $tpl->body }}">{{ __($tpl->title) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Message')</label>
                                <textarea name="message" id="singleMessageBody" rows="5" class="form--control form-two" placeholder="@lang('Write your message...')"></textarea>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="form-group">
                                <label class="label-two">@lang('Attachment (Image / Video / Audio / PDF)')</label>
                                <input type="file" name="media" class="form--control form-two">
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn--base btn-shadow">
                                <i class="lab la-telegram"></i> @lang('Send Instant Message')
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
            $('#customerPicker').on('change', function() {
                if ($(this).val()) $('#recipientPhoneInput').val($(this).val());
            });
            $('#templatePicker').on('change', function() {
                if ($(this).val()) $('#singleMessageBody').val($(this).val());
            });
        })(jQuery);
    </script>
@endpush
