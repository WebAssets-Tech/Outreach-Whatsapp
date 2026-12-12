<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebCampaignItem;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\ContactFileParser;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Scheduled Campaigns';
        $user      = getParentUser();

        $baseQuery = WaWebCampaign::where('user_id', $user->id);
        $stats     = [
            'total'      => (clone $baseQuery)->count(),
            'queued'     => (clone $baseQuery)->where('status', 'queued')->count(),
            'processing' => (clone $baseQuery)->where('status', 'processing')->count(),
            'paused'     => (clone $baseQuery)->where('status', 'paused')->count(),
            'completed'  => (clone $baseQuery)->where('status', 'completed')->count(),
        ];

        $search = trim((string) $request->search);
        $status = trim((string) $request->status);

        $campaigns = (clone $baseQuery)
            ->with(['device', 'template', 'group'])
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->when(in_array($status, ['queued', 'processing', 'paused', 'completed'], true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        return view('Template::user.wa_web.campaigns.index', compact('pageTitle', 'campaigns', 'stats', 'search', 'status', 'user'));
    }

    public function create()
    {
        $pageTitle = 'Schedule WhatsApp Web Campaign';
        $user      = getParentUser();
        $campaign  = new WaWebCampaign([
            'message_type'  => 'text',
            'delay_min_sec' => 3,
            'delay_max_sec' => 8,
            'timezone'      => config('app.timezone'),
        ]);

        return view('Template::user.wa_web.campaigns.create', array_merge(
            compact('pageTitle', 'campaign', 'user'),
            $this->lookups($user->id)
        ));
    }

    public function store(Request $request)
    {
        $user = getParentUser();
        if (!featureAccessLimitCheck($user->wa_web_campaign_limit)) {
            $notify[] = ['error', 'You have reached your WhatsApp Web campaign limit.'];
            return back()->withNotify($notify)->withInput();
        }

        $type = (string) $request->input('type', $request->hasFile('media') ? MediaStorage::detectTypeFromMime($request->file('media')->getMimeType()) : 'text');
        $request->validate($this->rules($type, false));
        if (in_array($type, ['location', 'poll'], true) && !$request->filled('template_id')) {
            TemplatePayloadBuilder::validateSemantics($request, $type);
        }

        $device     = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);
        $recipients = $this->collectRecipients($request, $user->id);

        if ($recipients->isEmpty()) {
            $notify[] = ['error', 'Please select a group, upload a contact sheet, or enter recipient numbers.'];
            return back()->withNotify($notify)->withInput();
        }

        $compiled   = $this->compileMessage($request, $type, $user->id);
        $scheduled  = $this->parseScheduledAt($request->scheduled_at, $request->timezone);

        $campaign = WaWebCampaign::create([
            'user_id'         => $user->id,
            'wa_device_id'    => $device->id,
            'wa_web_group_id' => $request->wa_web_group_id ?: null,
            'title'           => trim((string) $request->title),
            'message_type'    => $compiled['type'],
            'template_id'     => $compiled['template_id'],
            'body'            => $compiled['body'],
            'media_path'      => $compiled['media_path'],
            'meta'            => $compiled['meta'],
            'delay_min_sec'   => (int) $request->delay_min_sec,
            'delay_max_sec'   => (int) $request->delay_max_sec,
            'scheduled_at'    => $scheduled,
            'timezone'        => $request->timezone ?: config('app.timezone'),
            'status'          => 'queued',
            'total_count'     => $recipients->count(),
        ]);

        $now  = now();
        $rows = [];
        foreach ($recipients as $rec) {
            $rows[] = [
                'wa_web_campaign_id' => $campaign->id,
                'recipient_phone'    => $rec['phone'],
                'recipient_name'     => $rec['name'],
                'status'             => 'pending',
                'created_at'         => $now,
                'updated_at'         => $now,
            ];
        }
        foreach (array_chunk($rows, 250) as $chunk) {
            WaWebCampaignItem::insert($chunk);
        }

        decrementFeature($user, 'wa_web_campaign_limit');

        $notify[] = ['success', "Campaign scheduled successfully for {$recipients->count()} recipients."];
        return to_route('user.wa_web.campaigns.index')->withNotify($notify);
    }

    public function edit($id)
    {
        $user      = getParentUser();
        $campaign  = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);
        $pageTitle = 'Edit Scheduled Campaign - ' . $campaign->title;

        return view('Template::user.wa_web.campaigns.edit', array_merge(
            compact('pageTitle', 'campaign', 'user'),
            $this->lookups($user->id)
        ));
    }

    public function update(Request $request, $id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);
        $type     = (string) $request->input('type', $campaign->message_type ?: 'text');

        $request->validate($this->rules($type, true));
        if (in_array($type, ['location', 'poll'], true) && !$request->filled('template_id')) {
            TemplatePayloadBuilder::validateSemantics($request, $type);
        }

        $device    = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);
        $compiled  = $this->compileMessage($request, $type, $user->id, $campaign);
        $scheduled = $this->parseScheduledAt($request->scheduled_at, $request->timezone);

        $campaign->update([
            'wa_device_id'    => $device->id,
            'wa_web_group_id' => $request->wa_web_group_id ?: $campaign->wa_web_group_id,
            'title'           => trim((string) $request->title),
            'message_type'    => $compiled['type'],
            'template_id'     => $compiled['template_id'],
            'body'            => $compiled['body'],
            'media_path'      => $compiled['media_path'],
            'meta'            => $compiled['meta'],
            'delay_min_sec'   => (int) $request->delay_min_sec,
            'delay_max_sec'   => (int) $request->delay_max_sec,
            'scheduled_at'    => $scheduled,
            'timezone'        => $request->timezone ?: config('app.timezone'),
        ]);

        // Optionally append newly provided contacts
        $newRecipients = $this->collectRecipients($request, $user->id);
        $added         = 0;
        if ($newRecipients->isNotEmpty()) {
            $existing = $campaign->items()->pluck('recipient_phone')->all();
            $rows     = [];
            $now      = now();
            foreach ($newRecipients as $rec) {
                if (in_array($rec['phone'], $existing, true)) {
                    continue;
                }
                $rows[] = [
                    'wa_web_campaign_id' => $campaign->id,
                    'recipient_phone'    => $rec['phone'],
                    'recipient_name'     => $rec['name'],
                    'status'             => 'pending',
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ];
                $existing[] = $rec['phone'];
                $added++;
            }
            foreach (array_chunk($rows, 250) as $chunk) {
                WaWebCampaignItem::insert($chunk);
            }
            if ($added > 0) {
                $campaign->increment('total_count', $added);
                if ($campaign->status === 'completed') {
                    $campaign->update(['status' => 'queued']);
                }
            }
        }

        $notify[] = ['success', 'Campaign updated successfully.' . ($added > 0 ? " Added {$added} new recipients." : '')];
        return to_route('user.wa_web.campaigns.index')->withNotify($notify);
    }

    public function report($id)
    {
        $user      = getParentUser();
        $campaign  = WaWebCampaign::where('user_id', $user->id)->with(['device', 'template'])->findOrFail($id);
        $items     = $campaign->items()->latest()->paginate(getPaginate());
        $pageTitle = 'Campaign Report - ' . $campaign->title;

        return view('Template::user.wa_web.campaigns.report', compact('pageTitle', 'campaign', 'items'));
    }

    public function toggle($id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);

        if ($campaign->status === 'paused') {
            $campaign->status       = 'queued';
            $campaign->pause_reason = null;
        } elseif (in_array($campaign->status, ['queued', 'processing'], true)) {
            $campaign->status = 'paused';
        }
        $campaign->save();

        $notify[] = ['success', 'Campaign status updated.'];
        return back()->withNotify($notify);
    }

    public function retryFailed($id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);
        $retried  = $campaign->items()->where('status', 'failed')->update([
            'status'        => 'pending',
            'error_message' => null,
        ]);

        if ($retried > 0) {
            $campaign->update([
                'status'       => 'queued',
                'pause_reason' => null,
                'failed_count' => max(0, $campaign->failed_count - $retried),
            ]);
        }

        $notify[] = ['success', "Queued {$retried} failed items for retry."];
        return back()->withNotify($notify);
    }

    public function forceUnlock($id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);
        $campaign->update(['is_processing' => false]);

        $notify[] = ['success', 'Campaign lock released.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);
        MediaStorage::delete($campaign->media_path);
        MediaStorage::delete($campaign->meta['media_path'] ?? null);
        $campaign->items()->delete();
        $campaign->delete();

        $notify[] = ['success', 'Campaign deleted.'];
        return back()->withNotify($notify);
    }

    private function lookups(int $userId): array
    {
        $devices   = WaDevice::where('user_id', $userId)->orderBy('id')->get();
        $groups    = WaWebGroup::where('user_id', $userId)->withCount('customers')->orderBy('name')->get();
        $templates = WaWebTemplate::where('user_id', $userId)->where('status', 'active')->latest()->get();
        $timezones = DateTimeZone::listIdentifiers();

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

        return compact('devices', 'groups', 'templates', 'templatesJson', 'timezones');
    }

    private function rules(string $type, bool $isEdit): array
    {
        return array_merge([
            'title'          => 'required|string|max:150',
            'wa_device_id'   => 'required|integer',
            'wa_web_group_id'=> 'nullable|integer',
            'contact_file'   => 'nullable|file|mimes:csv,txt,xls,xlsx|max:10240',
            'numbers'        => 'nullable|string',
            'template_id'    => 'nullable|integer',
            'type'           => 'nullable|in:' . implode(',', TemplatePayloadBuilder::SUPPORTED_TYPES),
            'message'        => 'nullable|string',
            'scheduled_at'   => 'required|date',
            'timezone'       => 'nullable|timezone',
            'delay_min_sec'  => 'required|integer|min:1|max:60',
            'delay_max_sec'  => 'required|integer|gte:delay_min_sec|max:120',
        ], TemplatePayloadBuilder::validationRules($type, false));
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

    private function compileMessage(Request $request, string $type, int $userId, ?WaWebCampaign $existing = null): array
    {
        $tpl = $request->filled('template_id') ? WaWebTemplate::where('user_id', $userId)->find($request->template_id) : null;
        $existingMeta = $existing?->meta ?? ($tpl && $tpl->type === $type ? $tpl->resolvedMeta() : []);
        if (empty($existingMeta['media_path']) && $existing?->media_path) {
            $existingMeta['media_path'] = $existing->media_path;
        }

        $compiled = TemplatePayloadBuilder::buildFromRequest($request, $type, 'campaigns', $userId, $existingMeta);
        if ($compiled['body'] === '' && !$request->hasFile('media') && empty($existingMeta['media_path']) && $tpl) {
            $compiled['type']       = $tpl->type;
            $compiled['meta']       = $tpl->resolvedMeta();
            $compiled['body']       = (string) $tpl->body;
            $compiled['media_path'] = $tpl->media_path;
        }
        $compiled['template_id'] = $tpl?->id;

        return $compiled;
    }

    private function parseScheduledAt(string $dateTime, ?string $tz): Carbon
    {
        $sourceTz = $tz ?: config('app.timezone');
        return Carbon::parse($dateTime, $sourceTz)->setTimezone(config('app.timezone'));
    }
}
