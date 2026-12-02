@extends($activeTemplate . 'layouts.master')
@section('content')
    <div class="dashboard-container">
        <div class="container-top">
            <div class="container-top__left">
                <h5 class="container-top__title">{{ __($pageTitle) }}</h5>
                <p class="container-top__desc">@lang('Canned responses available inside the WhatsApp Web Inbox.')</p>
            </div>
            <div class="container-top__right">
                <button type="button" class="btn btn--base btn-shadow" data-bs-toggle="modal" data-bs-target="#quickReplyModal">
                    <i class="las la-plus"></i> @lang('New Quick Reply')
                </button>
            </div>
        </div>

        <div class="dashboard-container__body">
            <div class="dashboard-table">
                <table class="table table--responsive--lg">
                    <thead><tr><th>@lang('Title')</th><th>@lang('Message')</th><th>@lang('Action')</th></tr></thead>
                    <tbody>
                        @forelse ($quickReplies as $qr)
                            <tr>
                                <td>{{ __($qr->title) }}</td>
                                <td>{{ strLimit($qr->message, 80) }}</td>
                                <td>
                                    <form action="{{ route('user.wa_web.quick_replies.destroy', $qr->id) }}" method="POST" class="d-inline">
                                        @csrf @method('DELETE') <button type="submit" class="btn btn--danger btn-sm">@lang('Delete')</button>
                                    </form>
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

    <div class="modal custom--modal fade" id="quickReplyModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">@lang('Add Quick Reply')</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <form action="{{ route('user.wa_web.quick_replies.store') }}" method="POST">
                    @csrf
                    <div class="modal-body">
                        <div class="form-group"><label class="label-two">@lang('Title')</label><input type="text" name="title" class="form--control form-two" required></div>
                        <div class="form-group"><label class="label-two">@lang('Message')</label><textarea name="message" rows="4" class="form--control form-two" required></textarea></div>
                    </div>
                    <div class="modal-footer"><button type="submit" class="btn btn--base btn-shadow w-100">@lang('Save')</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
