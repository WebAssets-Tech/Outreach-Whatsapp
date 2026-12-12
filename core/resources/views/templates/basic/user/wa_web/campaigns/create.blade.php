@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Configure a scheduled WhatsApp Web campaign with timezone support, rich templates, and live preview.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark">
                    <i class="las la-undo"></i> @lang('Back')
                </a>
            </div>
        </div>

        <div class="dashboard-container__body">
            @include('Template::user.wa_web.campaigns._form')
        </div>
    </div>
@endsection
