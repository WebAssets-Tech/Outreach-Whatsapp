<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebBulkSendLog;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\ContactFileParser;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use App\Services\WaWeb\WaWebDripService;
use Illuminate\Http\Request;

class BulkSendController extends Controller
{
    public function index()
    {
        $pageTitle = 'Instant Bulk Send Logs';
        $user      = getParentUser();
        $logs      = WaWebBulkSendLog::where('user_id', $user->id)->with('device')->latest()->paginate(getPaginate());

        return view('Template::user.wa_web.bulk_send.index', compact('pageTitle', 'logs'));
    }

    public function create()
    {
        $pageTitle = 'Instant Bulk Message';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $groups    = WaWebGroup::where('user_id', $user->id)->withCount('customers')->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->where('status', 'active')->latest()->get();

        $templatesJson = $templates->mapWithKeys(fn ($t) => [
            $t->id => [
                'id'        => $t->id,
                'title'     => $t->title,
                'type'      => $t->type,
                'body'      => $t->body,
                'media_url' => $t->media_url,
                'meta'      => $t->resolvedMeta(),
            ],
        ]);

        return view('Template::user.wa_web.bulk_send.create', compact('pageTitle', 'devices', 'groups', 'templates', 'templatesJson'));
    }

    public function show($id)
    {
        $user      = getParentUser();
        $log       = WaWebBulkSendLog::where('user_id', $user->id)->with(['device', 'template'])->findOrFail($id);
        $pageTitle = 'Bulk Batch Report - ' . $log->title;
        $results   = is_array($log->results_json) ? $log->results_json : [];

        return view('Template::user.wa_web.bulk_send.show', compact('pageTitle', 'log', 'results'));
    }

    /**
     * Prepare an AJAX chunked bulk send session so large batches never hit web gateway timeouts.
     */
    public function prepare(Request $request)
    {
        $user = getParentUser();
        [$deviceIds, $recipients, $compiled] = $this->validateAndCompileBatch($request, $user->id);

        if ($recipients->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Select a group, upload a CSV/XLSX sheet, or enter valid phone numbers.'], 422);
        }

        $log = WaWebBulkSendLog::create([
            'user_id'      => $user->id,
            'wa_device_id' => $deviceIds[0],
            'device_ids'   => $deviceIds,
            'title'        => trim((string) $request->title) ?: ('Instant Bulk #' . now()->format('YmdHis')),
            'message_type' => $compiled['type'],
            'template_id'  => $compiled['template_id'],
            'total'        => $recipients->count(),
            'sent'         => 0,
            'failed'       => 0,
            'status'       => 'processing',
            'meta'         => $compiled['meta'],
            'payload'      => [
                'type'       => $compiled['type'],
                'delay_min'  => (int) $request->delay_min_sec,
                'delay_max'  => (int) $request->delay_max_sec,
                'recipients' => $recipients->all(),
            ],
            'results_json' => [],
        ]);

        return response()->json([
            'success'       => true,
            'log_id'        => $log->id,
            'total'         => $recipients->count(),
            'recipients'    => $recipients->all(),
            'delay_min'     => (int) $request->delay_min_sec,
            'delay_max'     => (int) $request->delay_max_sec,
            'send_next_url' => route('user.wa_web.bulk_send.send_next', $log->id),
            'show_url'      => route('user.wa_web.bulk_send.show', $log->id),
        ]);
    }

    /**
     * Dispatch a single contact in the prepared bulk send batch using round-robin device rotation.
     */
    public function sendNext(Request $request, $id)
    {
        $request->validate([
            'index' => 'required|integer|min:0',
        ]);

        $user = getParentUser();
        $log  = WaWebBulkSendLog::where('user_id', $user->id)->findOrFail($id);

        $recipients = (array) ($log->payload['recipients'] ?? []);
        $idx        = (int) $request->index;
        if (!isset($recipients[$idx])) {
            return response()->json(['success' => false, 'message' => 'Recipient index out of range.'], 404);
        }

        $rec       = $recipients[$idx];
        $deviceIds = !empty($log->device_ids) ? $log->device_ids : [$log->wa_device_id];
        $devices   = WaDevice::where('user_id', $user->id)
            ->where('status', 'authenticated')
            ->whereIn('id', $deviceIds)
            ->get()
            ->values();

        if ($devices->isEmpty()) {
            $log->update(['status' => 'paused']);
            return response()->json([
                'success'      => false,
                'ban_detected' => true,
                'status'       => 'failed',
                'error'        => 'No authenticated WhatsApp Web device available.',
            ]);
        }

        $device = $devices[$idx % $devices->count()];
        $vars   = ['name' => $rec['name'] ?: $rec['phone'], 'phone' => $rec['phone']];

        $meta = is_array($log->meta) ? $log->meta : [];
        if ($log->template_id && ($tpl = WaWebTemplate::where('user_id', $user->id)->find($log->template_id))) {
            $payload = TemplatePayloadBuilder::fromTemplate($tpl, $vars);
        } else {
            $payload = TemplatePayloadBuilder::buildBaileysPayload($log->message_type ?: 'text', $meta, $vars);
        }

        $itemStatus  = 'sent';
        $errorMsg    = null;
        $banDetected = false;
        $dripHelper  = new WaWebDripService();

        try {
            (new BaileysClient())->sendMessage($device->session_id, $rec['phone'], $payload);
            $log->increment('sent');
        } catch (\Throwable $e) {
            $itemStatus  = 'failed';
            $errorMsg    = $e->getMessage();
            $banDetected = $dripHelper->isBanOrRateLimit($errorMsg);
            $log->increment('failed');
        }

        $results   = is_array($log->results_json) ? $log->results_json : [];
        $results[] = [
            'phone'        => $rec['phone'],
            'name'         => $rec['name'],
            'device_title' => $device->title,
            'status'       => $itemStatus,
            'error'        => $errorMsg,
            'at'           => now()->toDateTimeString(),
        ];

        $log->refresh();
        $processed = $log->sent + $log->failed;
        $newStatus = $banDetected
            ? 'paused'
            : ($processed >= $log->total ? ($log->failed === $log->total ? 'failed' : 'completed') : 'processing');

        $log->update([
            'results_json' => $results,
            'status'       => $newStatus,
        ]);

        return response()->json([
            'success'      => true,
            'item_status'  => $itemStatus,
            'device_title' => $device->title,
            'error'        => $errorMsg,
            'ban_detected' => $banDetected,
            'log_status'   => $newStatus,
            'sent'         => $log->sent,
            'failed'       => $log->failed,
            'total'        => $log->total,
        ]);
    }

    /**
     * Synchronous store endpoint retained for simple POST submissions & backward compatibility.
     */
    public function store(Request $request)
    {
        $user = getParentUser();
        [$deviceIds, $recipients, $compiled] = $this->validateAndCompileBatch($request, $user->id);

        if ($recipients->isEmpty()) {
            $notify[] = ['error', 'Please select a group or enter at least one phone number.'];
            return back()->withNotify($notify);
        }

        $devices = WaDevice::where('user_id', $user->id)
            ->where('status', 'authenticated')
            ->whereIn('id', $deviceIds)
            ->get()
            ->values();

        if ($devices->isEmpty()) {
            $notify[] = ['error', 'No connected WhatsApp device found.'];
            return back()->withNotify($notify);
        }

        $client  = new BaileysClient();
        $sent    = 0;
        $failed  = 0;
        $results = [];
        $tpl     = $compiled['template_id'] ? WaWebTemplate::where('user_id', $user->id)->find($compiled['template_id']) : null;

        @set_time_limit(300);

        foreach ($recipients as $idx => $rec) {
            if ($idx > 0 && !app()->runningUnitTests()) {
                sleep(random_int((int) $request->delay_min_sec, (int) $request->delay_max_sec));
            }
            $device = $devices[$idx % $devices->count()];
            $vars   = ['name' => $rec['name'], 'phone' => $rec['phone']];

            $payload = $tpl
                ? TemplatePayloadBuilder::fromTemplate($tpl, $vars)
                : TemplatePayloadBuilder::buildBaileysPayload($compiled['type'], $compiled['meta'], $vars);

            try {
                $client->sendMessage($device->session_id, $rec['phone'], $payload);
                $sent++;
                $results[] = ['phone' => $rec['phone'], 'name' => $rec['name'], 'device_title' => $device->title, 'status' => 'sent', 'error' => null];
            } catch (\Throwable $e) {
                $failed++;
                $results[] = ['phone' => $rec['phone'], 'name' => $rec['name'], 'device_title' => $device->title, 'status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        WaWebBulkSendLog::create([
            'user_id'      => $user->id,
            'wa_device_id' => $devices[0]->id,
            'device_ids'   => $deviceIds,
            'title'        => trim((string) $request->title) ?: ('Instant Bulk #' . now()->format('YmdHis')),
            'message_type' => $compiled['type'],
            'template_id'  => $compiled['template_id'],
            'total'        => $recipients->count(),
            'sent'         => $sent,
            'failed'       => $failed,
            'status'       => $failed === $recipients->count() ? 'failed' : 'completed',
            'meta'         => $compiled['meta'],
            'payload'      => ['type' => $compiled['type'], 'delay_min' => $request->delay_min_sec, 'delay_max' => $request->delay_max_sec],
            'results_json' => $results,
        ]);

        $notify[] = ['success', "Bulk send completed: {$sent} sent, {$failed} failed."];
        return to_route('user.wa_web.bulk_send.index')->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        $log  = WaWebBulkSendLog::where('user_id', $user->id)->findOrFail($id);
        MediaStorage::delete($log->meta['media_path'] ?? null);
        $log->delete();

        $notify[] = ['success', 'Bulk send log deleted.'];
        return back()->withNotify($notify);
    }

    private function validateAndCompileBatch(Request $request, int $userId): array
    {
        $type = (string) $request->input('type', 'text');
        if (!$request->filled('type') && $request->hasFile('media')) {
            $type = MediaStorage::detectTypeFromMime($request->file('media')->getMimeType());
        }

        $rules = array_merge([
            'wa_device_id'    => 'nullable|integer',
            'device_ids'      => 'nullable|array',
            'device_ids.*'    => 'integer',
            'title'           => 'nullable|string|max:150',
            'wa_web_group_id' => 'nullable|integer',
            'group_ids'       => 'nullable|array',
            'group_ids.*'     => 'integer',
            'contact_file'    => 'nullable|file|mimes:csv,txt,xls,xlsx|max:10240',
            'numbers'         => 'nullable|string',
            'type'            => 'nullable|in:' . implode(',', TemplatePayloadBuilder::SUPPORTED_TYPES),
            'template_id'     => 'nullable|integer',
            'message'         => 'nullable|string',
            'delay_min_sec'   => 'required|integer|min:1|max:60',
            'delay_max_sec'   => 'required|integer|gte:delay_min_sec|max:120',
        ], TemplatePayloadBuilder::validationRules($type, false));

        $request->validate($rules);

        $rawDeviceIds = (array) $request->input('device_ids', []);
        if ($rawDeviceIds === [] && $request->filled('wa_device_id')) {
            $rawDeviceIds = [(int) $request->wa_device_id];
        }

        $devices = WaDevice::where('user_id', $userId)
            ->where('status', 'authenticated')
            ->whereIn('id', $rawDeviceIds)
            ->pluck('id')
            ->all();

        if ($devices === []) {
            abort(422, 'Select at least one connected WhatsApp Web device.');
        }

        $recipients = [];
        $groupIds   = array_values(array_unique(array_filter(array_merge(
            (array) $request->input('group_ids', []),
            $request->wa_web_group_id ? [(int) $request->wa_web_group_id] : []
        ))));

        if ($groupIds !== []) {
            $groups = WaWebGroup::where('user_id', $userId)->with('customers')->whereIn('id', $groupIds)->get();
            foreach ($groups as $g) {
                foreach ($g->customers as $c) {
                    $phone = preg_replace('/\D+/', '', (string) $c->phone);
                    if (strlen($phone) >= 7) {
                        $recipients[$phone] = ['phone' => $phone, 'name' => $c->name ?: $phone];
                    }
                }
            }
        }

        if ($request->hasFile('contact_file')) {
            foreach (ContactFileParser::parseFile($request->file('contact_file')) as $row) {
                $recipients[$row['phone']] = $row;
            }
        }

        if ($request->filled('numbers')) {
            foreach (ContactFileParser::parseText($request->numbers) as $row) {
                $recipients[$row['phone']] = $row;
            }
        }

        $tpl          = $request->filled('template_id') ? WaWebTemplate::where('user_id', $userId)->find($request->template_id) : null;
        $existingMeta = ($tpl && $tpl->type === $type) ? $tpl->resolvedMeta() : [];

        $compiled = TemplatePayloadBuilder::buildFromRequest($request, $type, 'outbound', $userId, $existingMeta);
        if ($compiled['body'] === '' && !$request->hasFile('media') && empty($existingMeta['media_path']) && $tpl) {
            $compiled['type'] = $tpl->type;
            $compiled['meta'] = $tpl->resolvedMeta();
            $compiled['body'] = (string) $tpl->body;
        }
        $compiled['template_id'] = $tpl?->id;

        return [$devices, collect(array_values($recipients)), $compiled];
    }
}
