@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Extract business leads (name, phone, website, rating, address) from Google Places and import directly into WhatsApp Web groups.')</p>
            </div>
            <div class="container-top__right">
                <a href="{{ route('user.wa_web.customers.index') }}" class="btn btn--dark"><i class="las la-users"></i> @lang('Web Audience')</a>
            </div>
        </div>

        <div class="dashboard-container__body">
            @if (!$hasApiKey)
                <div class="alert alert-warning mb-4">
                    <i class="las la-exclamation-triangle"></i>
                    @lang('Google Maps API key is not set yet in Admin General Settings. Configure it in Admin -> Settings -> General Settings to enable live scraping.')
                </div>
            @endif

            <div class="row gy-4">
                <div class="col-lg-4">
                    <div class="card custom--card">
                        <div class="card-header"><h6 class="mb-0"><i class="las la-search-location text--base me-1"></i> @lang('New Lead Scrape')</h6></div>
                        <div class="card-body">
                            <form action="{{ route('user.wa_web.web_scraping.store') }}" method="POST">
                                @csrf
                                <div class="form-group">
                                    <label class="label-two">@lang('Campaign Title (Optional)')</label>
                                    <input type="text" name="title" class="form--control form-two" value="{{ old('title') }}" placeholder="@lang('e.g. Dubai Real Estate Agencies')">
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Business Category / Niche')*</label>
                                    <input type="text" name="category" class="form--control form-two" value="{{ old('category') }}" placeholder="@lang('e.g. Dental Clinic, Real Estate, Cafe')" required>
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('City')*</label>
                                    <input type="text" name="city" class="form--control form-two" value="{{ old('city') }}" placeholder="@lang('e.g. Dubai')" required>
                                </div>
                                <div class="row gy-2">
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label class="label-two">@lang('State / Province')</label>
                                            <input type="text" name="state" class="form--control form-two" value="{{ old('state') }}">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label class="label-two">@lang('Country')</label>
                                            <input type="text" name="country" class="form--control form-two" value="{{ old('country') }}" placeholder="@lang('UAE')">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="label-two">@lang('Max Results (1-40)')</label>
                                    <input type="number" name="max_results" min="1" max="40" value="{{ old('max_results', 20) }}" class="form--control form-two">
                                </div>
                                <button type="submit" class="btn btn--base btn-shadow w-100" @disabled(!$hasApiKey)>
                                    <i class="las la-spider"></i> @lang('Start Scraping Leads')
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="dashboard-table">
                        <div class="dashboard-table__top"><h6 class="mb-0">@lang('Past Scrape Jobs')</h6></div>
                        <table class="table table--responsive--lg">
                            <thead>
                                <tr>
                                    <th>@lang('Title & Query')</th>
                                    <th>@lang('Location')</th>
                                    <th>@lang('Leads / With Phone')</th>
                                    <th>@lang('Created')</th>
                                    <th>@lang('Action')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($campaigns as $camp)
                                    <tr>
                                        <td>
                                            <a href="{{ route('user.wa_web.web_scraping.show', $camp->id) }}" class="fw-semibold text-decoration-none">
                                                {{ __($camp->title) }}
                                            </a>
                                            <div class="fs-12 text-muted">{{ $camp->query }}</div>
                                        </td>
                                        <td>{{ trim(implode(', ', array_filter([$camp->city, $camp->state, $camp->country]))) ?: '-' }}</td>
                                        <td>
                                            <span class="badge badge--info">{{ $camp->leads_count }}</span>
                                            <span class="badge badge--success">{{ $camp->valid_phones_count }} @lang('phones')</span>
                                        </td>
                                        <td>{{ diffForHumans($camp->created_at) }}</td>
                                        <td>
                                            <div class="btn--group">
                                                <a href="{{ route('user.wa_web.web_scraping.show', $camp->id) }}" class="btn btn--info btn-sm">@lang('View Leads')</a>
                                                <a href="{{ route('user.wa_web.web_scraping.export', ['id' => $camp->id, 'format' => 'xlsx']) }}" class="btn btn--dark btn-sm"><i class="las la-file-excel"></i></a>
                                                <form action="{{ route('user.wa_web.web_scraping.destroy', $camp->id) }}" method="POST" class="d-inline" onsubmit="return confirm('@lang('Delete scrape job and leads?')');">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn--danger btn-sm"><i class="las la-trash"></i></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <x-empty_message />
                                @endforelse
                            </tbody>
                        </table>
                        @if ($campaigns->hasPages())
                            <div class="mt-3">{{ paginateLinks($campaigns) }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
