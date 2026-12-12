@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Build reusable text, media, document, location, and poll templates with live WhatsApp preview.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.templates.index') }}" class="btn btn--dark">
                    <i class="las la-arrow-left"></i> @lang('Back to Templates')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            @include('Template::user.wa_web.templates._form')
        </div>
    </div>
@endsection
