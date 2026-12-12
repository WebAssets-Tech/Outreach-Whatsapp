@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Update schedule, timezone, message template, or add new recipients.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.campaigns.report', $campaign->id) }}" class="btn btn--info btn-sm">
                        <i class="las la-chart-bar"></i> @lang('Report')
                    </a>
                    <a href="{{ route('user.wa_web.campaigns.index') }}" class="btn btn--dark btn-sm">
                        <i class="las la-undo"></i> @lang('Back')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @include('Template::user.wa_web.campaigns._form')
        </div>
    </div>
@endsection
