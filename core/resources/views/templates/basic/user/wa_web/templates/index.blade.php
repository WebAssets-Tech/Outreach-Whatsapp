@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Create reusable WhatsApp Web templates without Meta approval.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#templateModal">
                    <i class="las la-plus"></i> @lang('New Template')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Title')</th>
                            <th>@lang('Type')</th>
                            <th>@lang('Preview')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($templates as $tpl)
                            <tr>
                                <td>{{ __($tpl->title) }}</td>
                                <td><span class="badge badge--info">{{ strtoupper($tpl->type) }}</span></td>
                                <td>{{ strLimit($tpl->body, 60) }}</td>
                                <td>
                                    <form action="{{ route('user.wa_web.templates.destroy', $tpl->id) }}" method="POST" class="d-inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
                @if ($templates->hasPages())
                    <div class="mt-3">{{ paginateLinks($templates) }}</div>
                @endif
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="templateModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">@lang('Save Local Template')</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="{{ route('user.wa_web.templates.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Title')</label>
                            <input type="text" name="title" class="form--control form-two" required>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Type')</label>
                            <select name="type" class="form--control form-two">
                                <option value="text">@lang('Text')</option>
                                <option value="image">@lang('Image')</option>
                                <option value="video">@lang('Video')</option>
                                <option value="document">@lang('Document')</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Body (supports {{name}}, {{phone}})')</label>
                            <textarea name="body" rows="4" class="form--control form-two"></textarea>
                        </div>
                        <div class="form-group">
                            <label class="label-two">@lang('Media File (Optional)')</label>
                            <input type="file" name="media" class="form--control form-two">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Template')</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
