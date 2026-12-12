@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Match one or more keywords and reply automatically with rich messages or saved templates.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.auto_replies.index') }}" class="btn btn--dark"><i class="las la-arrow-left"></i> @lang('Back')</a>
            </div>
        </div>
        <div class="dashboard-container__body">
            @include('Template::user.wa_web.auto_replies._form')
        </div>
    </div>
@endsection
