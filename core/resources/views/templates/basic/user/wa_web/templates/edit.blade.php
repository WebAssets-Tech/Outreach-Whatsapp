@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Modify template payload, media, or formatting with real-time preview.')</p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.templates.show', $template->id) }}" class="btn btn--info btn-shadow">
                        <i class="las la-eye"></i> @lang('View')
                    </a>
                    <a href="{{ route('user.wa_web.templates.index') }}" class="btn btn--dark">
                        <i class="las la-arrow-left"></i> @lang('Back to Templates')
                    </a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            @include('Template::user.wa_web.templates._form')
        </div>
    </div>
@endsection
