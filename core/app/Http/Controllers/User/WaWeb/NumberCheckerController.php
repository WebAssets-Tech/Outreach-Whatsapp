<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWaWebNumberCheck;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebNumberCheck;
use App\Models\WaWeb\WaWebNumberCheckItem;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\ContactFileParser;
use App\Services\WaWeb\NumberCheckRunner;
use App\Services\WaWeb\TabularExportService;
use Illuminate\Http\Request;

class NumberCheckerController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Number Checker';
        $user      = getParentUser();
        $checks    = WaWebNumberCheck::where('user_id', $user->id)->with('device')->latest()->paginate(getPaginate());
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $groups    = WaWebGroup::where('user_id', $user->id)->withCount('customers')->orderBy('name')->get();

        return view('Template::user.wa_web.number_checker.index', compact('pageTitle', 'checks', 'devices', 'groups'));
    }

    public function quickCheck(Request $request)
    {
        $request->validate([
            'wa_device_id' => 'required|integer',
            'phone'        => 'required|string|max:40',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);
        $phone  = ContactFileParser::sanitizePhone($request->phone);

        if (!$phone) {
            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('invalid_phone', 'error', ['Enter a valid phone number with country code (6-16 digits).']);
            }
            $notify[] = ['error', 'Enter a valid phone number with country code (6-16 digits).'];
            return back()->withNotify($notify);
        }

        try {
            $result = (new BaileysClient())->checkOnWhatsAppDetailed($device->session_id, $phone);

            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('number_checked', 'success', [
                    $result['exists'] ? 'Number is registered on WhatsApp.' : 'Number is not registered on WhatsApp.',
                ], $result);
            }

            $notify[] = [
                $result['exists'] ? 'success' : 'warning',
                $result['exists'] ? "{$phone} is active on WhatsApp." : "{$phone} is not registered on WhatsApp.",
            ];
            return back()->withNotify($notify);
        } catch (\Throwable $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('check_failed', 'error', [$e->getMessage()]);
            }
            $notify[] = ['error', $e->getMessage()];
            return back()->withNotify($notify);
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'           => 'nullable|string|max:150',
            'wa_device_id'    => 'required|integer',
            'wa_web_group_id' => 'nullable|integer',
            'numbers'         => 'nullable|string',
            'file'            => 'nullable|file|mimes:csv,txt,xlsx,xls|max:5120',
            'run_mode'        => 'nullable|in:now,queue',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);

        $entries = [];
        $source  = 'manual';

        if ($request->wa_web_group_id) {
            $group = WaWebGroup::where('user_id', $user->id)->with('customers')->find($request->wa_web_group_id);
            if ($group) {
                $source = 'group';
                foreach ($group->customers as $customer) {
                    $phone = ContactFileParser::sanitizePhone($customer->phone);
                    if ($phone) {
                        $entries[] = ['phone' => $phone, 'name' => $customer->name ?: $phone];
                    }
                }
            }
        }

        if ($request->filled('numbers')) {
            $entries = array_merge($entries, ContactFileParser::parseText($request->numbers));
        }

        if ($request->hasFile('file')) {
            $source  = 'csv';
            $entries = array_merge($entries, ContactFileParser::parseFile($request->file('file')));
        }

        $entries = ContactFileParser::deduplicate($entries);
        if (empty($entries)) {
            $notify[] = ['error', 'Please provide at least one valid phone number via text, CSV/Excel file, or group.'];
            return back()->withNotify($notify);
        }

        $check = WaWebNumberCheck::create([
            'user_id'      => $user->id,
            'wa_device_id' => $device->id,
            'title'        => $request->title ?: 'Number Scan #' . now()->format('YmdHis'),
            'source'       => $source,
            'status'       => 'pending',
            'total_count'  => count($entries),
        ]);

        $now  = now();
        $rows = array_map(fn ($entry) => [
            'wa_web_number_check_id' => $check->id,
            'phone'                  => $entry['phone'],
            'name'                   => $entry['name'],
            'status'                 => 'pending',
            'created_at'             => $now,
            'updated_at'             => $now,
        ], $entries);

        foreach (array_chunk($rows, 500) as $chunk) {
            WaWebNumberCheckItem::insert($chunk);
        }

        $runMode = $request->input('run_mode', 'now');
        if ($runMode === 'queue' && config('queue.default') !== 'sync') {
            ProcessWaWebNumberCheck::dispatch($check->id);
            $notify[] = ['success', 'Bulk number check queued (' . count($entries) . ' numbers).'];
        } else {
            $check = (new NumberCheckRunner())->processBatch($check, 25);
            if ($check->status === 'processing' && config('queue.default') !== 'sync') {
                ProcessWaWebNumberCheck::dispatch($check->id);
            }
            $notify[] = [
                $check->status === 'failed' ? 'warning' : 'success',
                $check->status === 'failed'
                    ? ($check->error_message ?: 'Scan saved, but device check failed.')
                    : "Number scan initialized ({$check->checked_count}/{$check->total_count} checked).",
            ];
        }

        return to_route('user.wa_web.number_checker.show', $check->id)->withNotify($notify);
    }

    public function show(Request $request, $id)
    {
        $user   = getParentUser();
        $check  = WaWebNumberCheck::where('user_id', $user->id)->with('device')->findOrFail($id);
        $filter = in_array($request->input('filter'), ['all', 'valid', 'invalid', 'pending'], true)
            ? $request->input('filter')
            : 'all';

        $items = $check->items()
            ->when($filter !== 'all', fn ($q) => $q->where('status', $filter))
            ->orderBy('id')
            ->paginate(getPaginate());

        $groups    = WaWebGroup::where('user_id', $user->id)->orderBy('name')->get();
        $pageTitle = 'Number Scan - ' . $check->title;

        return view('Template::user.wa_web.number_checker.report', compact('pageTitle', 'check', 'items', 'filter', 'groups'));
    }

    public function processBatch($id)
    {
        $user  = getParentUser();
        $check = WaWebNumberCheck::where('user_id', $user->id)->with('device')->findOrFail($id);
        $check = (new NumberCheckRunner())->processBatch($check, 25);

        $remaining = max(0, $check->total_count - $check->checked_count);

        return apiResponse('batch_processed', $check->status === 'failed' ? 'error' : 'success', [
            $check->status === 'failed'
                ? ($check->error_message ?: 'Batch processing failed.')
                : ($remaining === 0 ? 'Scan completed.' : 'Batch processed.'),
        ], [
            'status'          => $check->status,
            'total_count'     => $check->total_count,
            'checked_count'   => $check->checked_count,
            'valid_count'     => $check->valid_count,
            'invalid_count'   => $check->invalid_count,
            'remaining_count' => $remaining,
            'error_message'   => $check->error_message,
        ]);
    }

    public function export(Request $request, $id)
    {
        $user   = getParentUser();
        $check  = WaWebNumberCheck::where('user_id', $user->id)->findOrFail($id);
        $filter = in_array($request->input('filter'), ['all', 'valid', 'invalid', 'pending'], true)
            ? $request->input('filter')
            : 'valid';
        $format = $request->input('format', 'csv');

        $items = $check->items()
            ->when($filter !== 'all', fn ($q) => $q->where('status', $filter))
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            $notify[] = ['warning', 'No numbers match the selected filter to export.'];
            return back()->withNotify($notify);
        }

        $rows = $items->map(fn ($item) => [
            $item->name ?: $item->phone,
            $item->phone,
            $item->status === 'valid' ? 'Active on WhatsApp' : ($item->status === 'invalid' ? 'Not on WhatsApp' : ucfirst($item->status)),
            $item->jid ?? '',
            $item->checked_at ? $item->checked_at->format('Y-m-d H:i:s') : '',
        ])->all();

        return TabularExportService::download(
            "number-check-{$check->id}-{$filter}",
            ['Name', 'Phone', 'WhatsApp Status', 'WhatsApp JID', 'Checked At'],
            $rows,
            $format
        );
    }

    public function saveToGroup(Request $request, $id)
    {
        $request->validate([
            'wa_web_group_id' => 'nullable|integer',
            'new_group_name'  => 'nullable|string|max:120',
        ]);

        if (!$request->filled('wa_web_group_id') && !$request->filled('new_group_name')) {
            $notify[] = ['error', 'Select an existing group or enter a new group name.'];
            return back()->withNotify($notify);
        }

        $user  = getParentUser();
        $check = WaWebNumberCheck::where('user_id', $user->id)->findOrFail($id);

        $validItems = $check->items()->where('status', 'valid')->get();
        if ($validItems->isEmpty()) {
            $notify[] = ['warning', 'This scan has no verified WhatsApp numbers to save.'];
            return back()->withNotify($notify);
        }

        $group = $request->filled('new_group_name')
            ? WaWebGroup::firstOrCreate(
                ['user_id' => $user->id, 'name' => trim($request->new_group_name)],
                ['description' => 'Verified numbers from scan: ' . $check->title]
            )
            : WaWebGroup::where('user_id', $user->id)->findOrFail($request->wa_web_group_id);

        $added        = 0;
        $attached     = 0;
        $limitReached = false;

        foreach ($validItems as $item) {
            $existing = WaWebCustomer::where('user_id', $user->id)->where('phone', $item->phone)->first();
            if ($existing) {
                $customer = $existing;
            } else {
                if (!featureAccessLimitCheck($user->wa_web_contact_limit)) {
                    $limitReached = true;
                    continue;
                }
                $customer = WaWebCustomer::create([
                    'user_id'      => $user->id,
                    'wa_device_id' => $check->wa_device_id,
                    'name'         => $item->name ?: $item->phone,
                    'phone'        => $item->phone,
                    'source'       => 'checker',
                ]);
                decrementFeature($user, 'wa_web_contact_limit');
                $added++;
            }

            $group->customers()->syncWithoutDetaching([$customer->id]);
            $attached++;
        }

        $message  = "{$attached} verified numbers assigned to \"{$group->name}\" ({$added} new contacts created).";
        $notify[] = [$limitReached ? 'warning' : 'success', $limitReached ? "{$message} Contact limit reached for remaining new numbers." : $message];

        return back()->withNotify($notify);
    }

    public function sampleCsv()
    {
        $csv = implode("\r\n", [
            'name,phone',
            'Zahid Nazir,919876543210',
            'Maruf Ahmed,923001234567',
        ]) . "\r\n";

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="wa-web-number-checker-sample.csv"',
        ]);
    }

    public function destroy($id)
    {
        $user  = getParentUser();
        $check = WaWebNumberCheck::where('user_id', $user->id)->findOrFail($id);
        $check->items()->delete();
        $check->delete();

        $notify[] = ['success', 'Number check scan deleted.'];
        return to_route('user.wa_web.number_checker.index')->withNotify($notify);
    }
}
