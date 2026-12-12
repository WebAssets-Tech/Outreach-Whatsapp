<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\ContactFileParser;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use App\Services\WaWeb\WaWebDripService;
use Illuminate\Http\Request;

class DripCampaignController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Drip Campaigns';
        $user      = getParentUser();

        $baseQuery = WaWebDripCampaign::where('user_id', $user->id);
        $stats     = [
            'total'     => (clone $baseQuery)->count(),
            'active'    => (clone $baseQuery)->where('status', 'active')->count(),
            'paused'    => (clone $baseQuery)->where('status', 'paused')->count(),
            'completed' => (clone $baseQuery)->where('status', 'completed')->count(),
        ];

        $search = trim((string) $request->search);
        $status = trim((string) $request->status);

        $campaigns = (clone $baseQuery)
            ->with(['device', 'group', 'template'])
            ->withCount([
                'items',
                'items as sent_count'    => fn ($q) => $q->whereIn('status', ['sent', 'completed']),
                'items as partial_count' => fn ($q) => $q->where('status', 'sent_partial'),
                'items as failed_count'  => fn ($q) => $q->where('status', 'failed'),
                'items as pending_count' => fn ($q) => $q->where('status', 'pending'),
            ])
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->when(in_array($status, ['active', 'paused', 'completed'], true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        return view('Template::user.wa_web.drip_campaigns.index', compact('pageTitle', 'campaigns', 'stats', 'search', 'status', 'user'));
    }

    public function create()
    {
        $pageTitle = 'Create Drip Campaign';
        $user      = getParentUser();
        $drip      = new WaWebDripCampaign([
            'drip_mode'        => 'daily_batch',
            'message_type'     => 'text',
            'messages_per_day' => 50,
            'delay_min'        => 5,
            'delay_max'        => 15,
            'status'           => 'active',
        ]);

        return view('Template::user.wa_web.drip_campaigns.create', array_merge(
            compact('pageTitle', 'drip', 'user'),
            $this->formLookups($user->id)
        ));
    }

    public function store(Request $request)
    {
        $user = getParentUser();
        if (!featureAccessLimitCheck($user->wa_web_campaign_limit)) {
            $notify[] = ['error', 'You have reached your WhatsApp Web campaign limit.'];
            return back()->withNotify($notify)->withInput();
        }

        $validated = $this->validateDripRequest($request, $user->id, false);
        $recipients = $this->collectRecipients($request, $user->id);

        if ($recipients->isEmpty()) {
            $notify[] = ['error', 'Please select a contact group, upload a CSV/XLSX sheet, or enter valid phone numbers.'];
            return back()->withNotify($notify)->withInput();
        }

        $payloadData = $this->buildCampaignAttributes($request, $validated, $user->id);
        $payloadData['user_id']     = $user->id;
        $payloadData['status']      = 'active';
        $payloadData['next_run_at'] = $request->filled('scheduled_at') ? $request->scheduled_at : now();

        $drip = WaWebDripCampaign::create($payloadData);

        $rows = [];
        $now  = now();
        $firstRunAt = $drip->next_run_at ?: $now;
        $steps = $payloadData['steps_json'] ?? [];
        if (($payloadData['drip_mode'] ?? 'daily_batch') === 'sequence' && !empty($steps[0]['delay_hours'])) {
            $firstRunAt = (clone $now)->addHours((int) $steps[0]['delay_hours']);
        }

        foreach ($recipients as $rec) {
            $rows[] = [
                'wa_web_drip_campaign_id' => $drip->id,
                'recipient_phone'         => $rec['phone'],
                'recipient_name'          => $rec['name'],
                'current_step'            => 0,
                'next_send_at'            => $firstRunAt,
                'status'                  => 'pending',
                'created_at'              => $now,
                'updated_at'              => $now,
            ];
        }

        foreach (array_chunk($rows, 250) as $chunk) {
            WaWebDripItem::insert($chunk);
        }

        decrementFeature($user, 'wa_web_campaign_limit');

        $notify[] = ['success', "Drip campaign scheduled with {$recipients->count()} recipients."];
        return to_route('user.wa_web.drip.show', $drip->id)->withNotify($notify);
    }

    public function show(Request $request, $id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)
            ->with(['device', 'group', 'template', 'secondTemplate'])
            ->findOrFail($id);

        $filterStatus = trim((string) $request->status);
        $items        = $drip->items()
            ->when(in_array($filterStatus, ['pending', 'sent', 'sent_partial', 'failed', 'completed'], true), fn ($q) => $q->where('status', $filterStatus))
            ->orderByDesc('id')
            ->paginate(getPaginate())
            ->withQueryString();

        $progress   = $drip->getProgressStats();
        $pageTitle  = 'Drip Campaign - ' . $drip->title;
        $deviceMap  = WaDevice::where('user_id', $user->id)->get()->keyBy('id');

        return view('Template::user.wa_web.drip_campaigns.show', compact(
            'pageTitle',
            'drip',
            'items',
            'progress',
            'filterStatus',
            'deviceMap'
        ));
    }

    public function liveStatus($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);

        return response()->json([
            'success'      => true,
            'status'       => $drip->status,
            'is_processing'=> (bool) $drip->is_processing,
            'is_stale_lock'=> $drip->isLockStale(WaWebDripService::STALE_LOCK_MINUTES),
            'stop_batch'   => (bool) $drip->stop_batch,
            'pause_reason' => $drip->pause_reason,
            'last_run_at'  => $drip->last_run_at ? showDateTime($drip->last_run_at) : null,
            'next_run_at'  => $drip->next_run_at ? showDateTime($drip->next_run_at) : null,
            'progress'     => $drip->getProgressStats(),
            'recent_items' => $drip->items()->orderByDesc('updated_at')->take(15)->get()->map(fn ($i) => [
                'id'              => $i->id,
                'recipient_phone' => $i->recipient_phone,
                'recipient_name'  => $i->recipient_name,
                'status'          => $i->status,
                'error_message'   => $i->error_message,
                'response_meta'   => $i->response_meta,
                'sent_at'         => $i->sent_at ? showDateTime($i->sent_at) : null,
            ]),
        ]);
    }

    public function edit($id)
    {
        $user      = getParentUser();
        $drip      = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        $pageTitle = 'Edit Drip Campaign - ' . $drip->title;

        return view('Template::user.wa_web.drip_campaigns.edit', array_merge(
            compact('pageTitle', 'drip', 'user'),
            $this->formLookups($user->id)
        ));
    }

    public function update(Request $request, $id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);

        $validated   = $this->validateDripRequest($request, $user->id, true, $drip);
        $payloadData = $this->buildCampaignAttributes($request, $validated, $user->id, $drip);

        if ($request->filled('scheduled_at')) {
            $payloadData['next_run_at'] = $request->scheduled_at;
        }

        $drip->update($payloadData);

        // Optionally append newly added numbers/contacts without disturbing completed rows
        $newRecipients = $this->collectRecipients($request, $user->id);
        $addedCount    = 0;
        if ($newRecipients->isNotEmpty()) {
            $existingPhones = $drip->items()->pluck('recipient_phone')->all();
            $toInsert       = [];
            $now            = now();
            foreach ($newRecipients as $rec) {
                if (in_array($rec['phone'], $existingPhones, true)) {
                    continue;
                }
                $toInsert[] = [
                    'wa_web_drip_campaign_id' => $drip->id,
                    'recipient_phone'         => $rec['phone'],
                    'recipient_name'          => $rec['name'],
                    'current_step'            => 0,
                    'next_send_at'            => $drip->next_run_at ?: $now,
                    'status'                  => 'pending',
                    'created_at'              => $now,
                    'updated_at'              => $now,
                ];
                $existingPhones[] = $rec['phone'];
                $addedCount++;
            }
            foreach (array_chunk($toInsert, 250) as $chunk) {
                WaWebDripItem::insert($chunk);
            }
            if ($addedCount > 0 && $drip->status === 'completed') {
                $drip->update(['status' => 'active']);
            }
        }

        $msg = 'Drip campaign updated successfully.' . ($addedCount > 0 ? " Added {$addedCount} new recipients." : '');
        $notify[] = ['success', $msg];
        return to_route('user.wa_web.drip.show', $drip->id)->withNotify($notify);
    }

    public function toggleStatus($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);

        if ($drip->status === 'active') {
            $drip->update(['status' => 'paused', 'stop_batch' => false]);
        } else {
            $drip->update([
                'status'       => 'active',
                'stop_batch'   => false,
                'pause_reason' => null,
                'next_run_at'  => now(),
            ]);
        }

        $notify[] = ['success', 'Drip campaign status updated to ' . $drip->status . '.'];
        return back()->withNotify($notify);
    }

    public function forceRun($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);

        if ($drip->status !== 'active') {
            $drip->update(['status' => 'active', 'stop_batch' => false, 'pause_reason' => null]);
        }

        $summary = (new WaWebDripService())->processCampaign($drip, true);
        $msg     = sprintf(
            'Batch executed: %d sent, %d partial, %d failed.%s',
            $summary['sent'] ?? 0,
            $summary['partial'] ?? 0,
            $summary['failed'] ?? 0,
            !empty($summary['reason']) ? ' (' . $summary['reason'] . ')' : ''
        );

        $notify[] = [!empty($summary['paused']) && empty($summary['sent']) ? 'warning' : 'success', $msg];
        return back()->withNotify($notify);
    }

    public function resendFailed($id)
    {
        $user  = getParentUser();
        $drip  = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        $count = WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->whereIn('status', ['failed', 'sent_partial'])
            ->count();

        // Keep response_meta on sent_partial items so Msg #1 is not resent!
        WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->where('status', 'failed')
            ->update([
                'status'        => 'pending',
                'next_send_at'  => now(),
                'error_message' => null,
            ]);

        WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)
            ->where('status', 'sent_partial')
            ->update([
                'next_send_at'  => now(),
                'error_message' => null,
            ]);

        if ($count > 0) {
            $drip->update([
                'status'       => 'active',
                'stop_batch'   => false,
                'pause_reason' => null,
                'next_run_at'  => now(),
            ]);
        }

        $notify[] = ['success', "Queued {$count} failed/partial recipients for retry."];
        return back()->withNotify($notify);
    }

    public function stopBatch(Request $request, $id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        $drip->update(['stop_batch' => true]);

        if (!$drip->is_processing) {
            $drip->update(['status' => 'paused', 'stop_batch' => false, 'pause_reason' => 'Stopped by user.']);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Stop signal registered.']);
        }

        $notify[] = ['success', 'Stop batch signal sent. Running batches will pause safely before the next contact.'];
        return back()->withNotify($notify);
    }

    public function forceUnlock(Request $request, $id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        $drip->update([
            'is_processing' => false,
            'stop_batch'    => false,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Campaign processing lock cleared.']);
        }

        $notify[] = ['success', 'Processing lock cleared safely.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);

        MediaStorage::delete($drip->meta['media_path'] ?? null);
        MediaStorage::delete($drip->second_meta['media_path'] ?? null);
        $drip->items()->delete();
        $drip->delete();

        $notify[] = ['success', 'Drip campaign deleted successfully.'];
        return to_route('user.wa_web.drip.index')->withNotify($notify);
    }

    private function formLookups(int $userId): array
    {
        $devices   = WaDevice::where('user_id', $userId)->orderBy('id')->get();
        $groups    = WaWebGroup::where('user_id', $userId)->withCount('customers')->orderBy('name')->get();
        $templates = WaWebTemplate::where('user_id', $userId)->where('status', 'active')->latest()->get();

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

        return compact('devices', 'groups', 'templates', 'templatesJson');
    }

    private function validateDripRequest(Request $request, int $userId, bool $isUpdate = false, ?WaWebDripCampaign $existing = null): array
    {
        $dripMode      = (string) $request->input('drip_mode', 'daily_batch');
        $isDevRotation = $request->boolean('is_device_rotation');
        $msgType       = (string) $request->input('message_type', 'text');
        $hasSecond     = $request->boolean('has_second_message');
        $secType       = (string) $request->input('second_message_type', 'text');

        $rules = [
            'title'               => 'required|string|max:150',
            'drip_mode'           => 'required|in:daily_batch,sequence',
            'wa_web_group_id'     => 'nullable|integer',
            'contact_file'        => 'nullable|file|mimes:csv,txt,xls,xlsx|max:10240',
            'numbers'             => 'nullable|string',
            'is_device_rotation'  => 'nullable|boolean',
            'wa_device_id'        => $isDevRotation ? 'nullable|integer' : 'required|integer',
            'device_ids'          => $isDevRotation ? 'required|array|min:1' : 'nullable|array',
            'device_ids.*'        => 'integer',
            'messages_per_day'    => 'required|integer|min:1|max:10000',
            'delay_min'           => 'required|integer|min:1|max:120',
            'delay_max'           => 'required|integer|gte:delay_min|max:300',
            'scheduled_at'        => 'nullable|date',
            'message_type'        => 'required|in:text,template,template_rotation,image,video,audio,document,location,poll',
            'has_second_message'  => 'nullable|boolean',
            'second_message_type' => $hasSecond ? 'required|in:text,template,image,video,audio,document,location,poll' : 'nullable|string',
        ];

        if ($dripMode === 'sequence') {
            $rules['steps']                = 'required|array|min:1';
            $rules['steps.*.delay_hours']  = 'required|integer|min:0|max:720';
            $rules['steps.*.template_id']  = 'nullable|integer';
            $rules['steps.*.message']      = 'nullable|string';
        } elseif ($msgType === 'template') {
            $rules['template_id'] = 'required|integer';
        } elseif ($msgType === 'template_rotation') {
            $rules['template_ids']   = 'required|array|min:1';
            $rules['template_ids.*'] = 'integer';
        } elseif (in_array($msgType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
            $existingMedia1 = $existing && $existing->message_type === $msgType && !empty($existing->meta['media_path']);
            $rules          = array_merge($rules, TemplatePayloadBuilder::validationRules($msgType, !$existingMedia1));
        }

        if ($dripMode === 'daily_batch' && $hasSecond) {
            if ($secType === 'template') {
                $rules['second_template_id'] = 'required|integer';
            } elseif (in_array($secType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
                $existingMedia2 = $existing && $existing->second_message_type === $secType && !empty($existing->second_meta['media_path']);
                $secRules       = TemplatePayloadBuilder::validationRules($secType, !$existingMedia2);
                foreach ($secRules as $k => $v) {
                    if ($k === 'media') {
                        $rules['second_media'] = $v;
                    } else {
                        $rules[str_replace('meta.', 'second_meta.', $k)] = $v;
                    }
                }
            }
        }

        $validated = $request->validate($rules);

        if ($dripMode === 'daily_batch' && in_array($msgType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
            TemplatePayloadBuilder::validateSemantics($request, $msgType, 'meta');
        }
        if ($dripMode === 'daily_batch' && $hasSecond && in_array($secType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
            TemplatePayloadBuilder::validateSemantics($request, $secType, 'second_meta');
        }

        return $validated;
    }

    private function buildCampaignAttributes(Request $request, array $validated, int $userId, ?WaWebDripCampaign $existing = null): array
    {
        $isDevRotation = $request->boolean('is_device_rotation');
        $deviceIds     = $isDevRotation
            ? WaDevice::where('user_id', $userId)->whereIn('id', (array) $request->device_ids)->pluck('id')->all()
            : [];

        $primaryDeviceId = $isDevRotation
            ? ($deviceIds[0] ?? WaDevice::where('user_id', $userId)->value('id'))
            : WaDevice::where('user_id', $userId)->findOrFail($request->wa_device_id)->id;

        $msgType    = (string) $request->input('message_type', 'text');
        $meta       = $existing ? ($existing->meta ?? []) : [];
        $templateId = null;
        $templateIds = null;

        if ($msgType === 'template') {
            $templateId = WaWebTemplate::where('user_id', $userId)->findOrFail($request->template_id)->id;
            $meta       = [];
        } elseif ($msgType === 'template_rotation') {
            $templateIds = WaWebTemplate::where('user_id', $userId)
                ->whereIn('id', (array) $request->template_ids)
                ->pluck('id')
                ->all();
            $meta = [];
        } elseif (in_array($msgType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
            $compiled = TemplatePayloadBuilder::buildFromRequest(
                $request,
                $msgType,
                'drips',
                $userId,
                $existing?->meta ?? null,
                'media',
                'meta'
            );
            $meta = $compiled['meta'];
        }

        $hasSecond   = $request->boolean('has_second_message') && $validated['drip_mode'] === 'daily_batch';
        $secType     = $hasSecond ? (string) $request->input('second_message_type', 'text') : null;
        $secTplId    = null;
        $secMeta     = null;

        if ($hasSecond) {
            if ($secType === 'template') {
                $secTplId = WaWebTemplate::where('user_id', $userId)->findOrFail($request->second_template_id)->id;
            } elseif (in_array($secType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
                $compiledSec = TemplatePayloadBuilder::buildFromRequest(
                    $request,
                    $secType,
                    'drips',
                    $userId,
                    $existing?->second_meta ?? null,
                    'second_media',
                    'second_meta'
                );
                $secMeta = $compiledSec['meta'];
            }
        }

        $stepsJson = [];
        if ($validated['drip_mode'] === 'sequence') {
            foreach ((array) $request->input('steps', []) as $s) {
                $tplId = !empty($s['template_id']) ? (int) $s['template_id'] : null;
                $msg   = trim((string) ($s['message'] ?? ''));
                if ($tplId || $msg !== '') {
                    $stepsJson[] = [
                        'delay_hours' => max(0, (int) ($s['delay_hours'] ?? 0)),
                        'template_id' => $tplId,
                        'message'     => $msg,
                    ];
                }
            }
        }

        return [
            'wa_device_id'        => $primaryDeviceId,
            'wa_web_group_id'     => $request->wa_web_group_id ?: null,
            'title'               => trim((string) $request->title),
            'drip_mode'           => $validated['drip_mode'],
            'is_device_rotation'  => $isDevRotation,
            'device_ids'          => $isDevRotation ? $deviceIds : [$primaryDeviceId],
            'message_type'        => $msgType,
            'template_id'         => $templateId,
            'template_ids'        => $templateIds,
            'meta'                => $meta,
            'has_second_message'  => $hasSecond,
            'second_message_type' => $secType,
            'second_template_id'  => $secTplId,
            'second_meta'         => $secMeta,
            'messages_per_day'    => (int) $validated['messages_per_day'],
            'delay_min'           => (int) $validated['delay_min'],
            'delay_max'           => (int) $validated['delay_max'],
            'steps_json'          => $stepsJson,
        ];
    }

    private function collectRecipients(Request $request, int $userId)
    {
        $entries = [];

        if ($request->filled('wa_web_group_id')) {
            $group = WaWebGroup::where('user_id', $userId)->with('customers')->find($request->wa_web_group_id);
            if ($group) {
                foreach ($group->customers as $c) {
                    $phone = preg_replace('/\D+/', '', (string) $c->phone);
                    if (strlen($phone) >= 7) {
                        $entries[$phone] = ['phone' => $phone, 'name' => $c->name ?: $phone];
                    }
                }
            }
        }

        if ($request->hasFile('contact_file')) {
            foreach (ContactFileParser::parseFile($request->file('contact_file')) as $row) {
                $entries[$row['phone']] = $row;
            }
        }

        if ($request->filled('numbers')) {
            foreach (ContactFileParser::parseText($request->numbers) as $row) {
                $entries[$row['phone']] = $row;
            }
        }

        return collect(array_values($entries));
    }
}
