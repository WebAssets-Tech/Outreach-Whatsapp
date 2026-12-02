@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Keyword-based automated responses for incoming WhatsApp Web messages.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#autoReplyModal">
                    <i class="las la-plus"></i> @lang('New Auto Reply')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead>
                        <tr>
                            <th>@lang('Keyword')</th>
                            <th>@lang('Match Type')</th>
                            <th>@lang('Device')</th>
                            <th>@lang('Reply')</th>
                            <th>@lang('Status')</th>
                            <th>@lang('Action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($autoReplies as $rule)
                            <tr>
                                <td><code>{{ $rule->keyword }}</code></td>
                                <td><span class="badge badge--info">{{ strtoupper($rule->match_type) }}</span></td>
                                <td>{{ __($rule->device->title ?? __('All Devices')) }}</td>
                                <td>{{ strLimit($rule->reply_text, 50) }}</td>
                                <td>
                                    @if ($rule->is_active)
                                        <span class="badge badge--success">@lang('Active')</span>
                                    @else
                                        <span class="badge badge--warning">@lang('Disabled')</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn--group">
                                        <form action="{{ route('user.wa_web.auto_replies.toggle', $rule->id) }}" method="POST" class="d-inline">
                                            @csrf <button type="submit" class="btn btn--dark btn-sm">{{ $rule->is_active ? __('Disable') : __('Enable') }}</button>
                                        </form>
                                        <form action="{{ route('user.wa_web.auto_replies.destroy', $rule->id) }}" method="POST" class="d-inline">
                                            @csrf @method('DELETE') <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty_message />
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal custom--modal fade" id="autoReplyModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Add Auto Reply Rule')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.auto_replies.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group">
                            <label class="label-two">@lang('Device (Optional - All if blank)')</label>
                            <select name="wa_device_id" class="form--control form-two">
                                <option value="">@lang('All Devices')</option>
                                @foreach ($devices as $dev) <option value="{{ $dev->id }}">{{ __($dev->title) }}</option> @endforeach
                            </select>
                        </div>
                        <div class="form-group"><label class="label-two">@lang('Keyword')</label><input type="text" name="keyword" class="form--control form-two" required></div>
                        <div class="form-group">
                            <label class="label-two">@lang('Match Type')</label>
                            <select name="match_type" class="form--control form-two">
                                <option value="contains">@lang('Contains')</option>
                                <option value="exact">@lang('Exact Match')</option>
                            </select>
                        </div>
                        <div class="form-group"><label class="label-two">@lang('Reply Message')</label><textarea name="reply_text" rows="4" class="form--control form-two" required></textarea></div>
                        <div class="form-group"><label class="label-two">@lang('Image Attachment (Optional)')</label><input type="file" name="media" class="form--control form-two"></div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save Rule')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
