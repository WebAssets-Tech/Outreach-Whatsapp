@props(['text' => null])
<tr class="text-center empty-message-row">
    <td colspan="100%" class="text-center">
        <div class="py-5">
            <img src="{{ asset('assets/images/no-data.gif') }}" class="empty-message" alt="No data">
            <span class="d-block">{{ $text ? __($text) : __($emptyMessage ?? 'No data found') }}</span>
            <span class="d-block fs-13 text-muted">@lang('There are no available data to display on this table at the moment.')</span>
        </div>
    </td>
</tr>
