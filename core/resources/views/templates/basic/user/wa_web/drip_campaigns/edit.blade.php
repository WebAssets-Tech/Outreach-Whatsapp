@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Update quotas, devices, templates, follow-up message, or append new recipients.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.drip.show', $drip->id) }}" class="btn btn--info btn-shadow">
                        <i class="las la-chart-line"></i> @lang('Live Tracking')
                    </a>
                    <a href="{{ route('user.wa_web.drip.index') }}" class="btn btn--dark">
                        <i class="las la-arrow-left"></i> @lang('Back')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @include('Template::user.wa_web.drip_campaigns._form')
        </div>
    </div>
@endsection
