@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">
                    @lang('Query:') <code>{{ $campaign->query }}</code> &bull;
                    @lang('Total Found:') <strong>{{ $campaign->total_found }}</strong>
                </p>
            </div>
            <div class="container-top__right">
                <div class="btn--group">
                    <a href="{{ route('user.wa_web.web_scraping.export', ['id' => $campaign->id, 'format' => 'csv']) }}" class="btn btn--dark btn-sm"><i class="las la-file-csv"></i> @lang('CSV')</a>
                    <a href="{{ route('user.wa_web.web_scraping.export', ['id' => $campaign->id, 'format' => 'xlsx']) }}" class="btn btn--outline-base btn-sm"><i class="las la-file-excel"></i> @lang('Excel')</a>
                    <button type="button" class="btn btn--base btn-sm" data-bs-toggle="modal" data-bs-target="#importLeadsGroupModal">
                        <i class="las la-user-plus"></i> @lang('Import to Audience Group')
                    </button>
                    <a href="{{ route('user.wa_web.web_scraping.index') }}" class="btn btn--dark btn-sm"><i class="las la-arrow-left"></i> @lang('Back')</a>
                </div>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="btn-group btn-group-sm">
                    <a href="{{ route('user.wa_web.web_scraping.show', $campaign->id) }}" class="btn {{ !$onlyPhone ? 'btn--base' : 'btn-outline-secondary' }}">@lang('All Leads')</a>
                    <a href="{{ route('user.wa_web.web_scraping.show', ['id' => $campaign->id, 'has_phone' => 1]) }}" class="btn {{ $onlyPhone ? 'btn--base' : 'btn-outline-secondary' }}">@lang('With Phone Number Only')</a>
                </div>
            </div>

            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th style="width:36px;"><input type="checkbox" id="chkAllLeads" data-wa-el="chk-all-leads"></th>
                            <th>@lang('Business Name')</th>
                            <th>@lang('Phone')</th>
                            <th>@lang('Website')</th>
                            <th>@lang('Address')</th>
                            <th>@lang('Rating')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($leads as $lead)
                            <tr>
                                <td>
                                    @if ($lead->phone)
                                        <input type="checkbox" class="leadChk" name="lead_ids[]" form="importLeadsGroupForm" value="{{ $lead->id }}">
                                    @endif
                                </td>
                                <td><strong>{{ $lead->name }}</strong></td>
                                <td>
                                    @if ($lead->phone)
                                        <code>{{ $lead->phone }}</code>
                                    @else
                                        <span class="text-muted fs-12">@lang('No phone')</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($lead->website)
                                        <a href="{{ $lead->website }}" target="_blank" class="text-decoration-underline fs-12">{{ strLimit($lead->website, 32) }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="fs-12">{{ strLimit($lead->address, 48) ?: '-' }}</td>
                                <td>
                                    @if ($lead->rating !== null)
                                        <span class="badge badge--warning">{{ number_format((float) $lead->rating, 1) }} <i class="las la-star"></i></span>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($leads->hasPages())
                    <div class="mt-3">{{ paginateLinks($leads) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="importLeadsGroupModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Import Phone-Valid Leads to Group')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form id="importLeadsGroupForm" action="{{ route('user.wa_web.web_scraping.import_group', $campaign->id) }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <p class="fs-13 text-muted">@lang('Selected checked leads (or all leads with valid phone numbers if none checked) will be imported.')</p>
                        <div class="form-group">
                            <label class="label-two">@lang('Existing Web Audience Group')</label>
                            <select name="wa_web_group_id" class="form--control form-two">
                                <option value="">@lang('-- Choose Existing Group --')</option>
                                @foreach ($groups as $g)
                                    <option value="{{ $g->id }}">{{ __($g->name) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="label-two">@lang('Or Create New Group Name')</label>
                            <input type="text" name="new_group_name" class="form--control form-two" placeholder="@lang('e.g.') {{ $campaign->title }}">
                        </div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Import Leads Now')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        document.querySelector('[data-wa-el="chk-all-leads"]')?.addEventListener('change', function() {
            document.querySelectorAll('.leadChk').forEach(c => c.checked = this.checked);
        });
    </script>
@endpush
