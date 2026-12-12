@php
    $isEdit = $template->exists;
    $actionUrl = $isEdit ? route('user.wa_web.templates.update', $template->id) : route('user.wa_web.templates.store');
@endphp

<form action="{{ $actionUrl }}" method="POST" enctype="multipart/form-data">
    @csrf
    <div class="row gy-4">
        <div class="col-lg-7">
            <div class="card custom--card">
                <div class="card-body">
                    <div class="row gy-3 mb-3">
                        <div class="col-md-8">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Template Title')*</label>
                                <input type="text" name="title" class="form--control form-two"
                                    value="{{ old('title', $template->title) }}"
                                    placeholder="@lang('e.g. Welcome Onboarding Offer')" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group mb-0">
                                <label class="label-two">@lang('Status')</label>
                                <select name="status" class="form--control form-two">
                                    <option value="active" @selected(old('status', $template->status ?: 'active') === 'active')>@lang('Active')</option>
                                    <option value="inactive" @selected(old('status', $template->status ?: 'active') === 'inactive')>@lang('Inactive')</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    @include('Template::user.wa_web.partials.rich_composer', [
                        'composerId'   => 'waTemplateComposer',
                        'previewId'    => 'waTemplatePhonePreview',
                        'selectedType' => old('type', $template->type ?: 'text'),
                        'metaValues'   => $meta,
                    ])

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn--base btn-shadow flex-grow-1">
                            <i class="las la-save"></i> {{ $isEdit ? __('Update Template') : __('Create Template') }}
                        </button>
                        <a href="{{ route('user.wa_web.templates.index') }}" class="btn btn--dark">
                            @lang('Cancel')
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="sticky-top" style="top: 85px; z-index: 1;">
                @include('Template::user.wa_web.partials.phone_preview', [
                    'previewId'   => 'waTemplatePhonePreview',
                    'initialType' => old('type', $template->type ?: 'text'),
                    'initialMeta' => $meta,
                ])
            </div>
        </div>
    </div>
</form>
