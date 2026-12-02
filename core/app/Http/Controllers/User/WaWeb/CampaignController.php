<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebCampaignItem;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web Scheduled Campaigns';
        $user      = getParentUser();
        $campaigns = WaWebCampaign::where('user_id', $user->id)->with('device')->latest()->paginate(getPaginate());

        return view('Template::user.wa_web.campaigns.index', compact('pageTitle', 'campaigns', 'user'));
    }

    public function create()
    {
        $pageTitle = 'Schedule WhatsApp Web Campaign';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $groups    = WaWebGroup::where('user_id', $user->id)->withCount('customers')->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->latest()->get();

        return view('Template::user.wa_web.campaigns.create', compact('pageTitle', 'devices', 'groups', 'templates', 'user'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'          => 'required|string|max:150',
            'wa_device_id'   => 'required|integer',
            'wa_web_group_id'=> 'nullable|integer',
            'numbers'        => 'nullable|string',
            'message'        => 'nullable|string',
            'media'          => 'nullable|file|max:16384',
            'scheduled_at'   => 'required|date',
            'delay_min_sec'  => 'required|integer|min:1|max:60',
            'delay_max_sec'  => 'required|integer|gte:delay_min_sec|max:120',
        ]);

        $user = getParentUser();
        if (!featureAccessLimitCheck($user->wa_web_campaign_limit)) {
            $notify[] = ['error', 'You have reached your WhatsApp Web campaign limit.'];
            return back()->withNotify($notify);
        }

        $device     = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);
        $recipients = collect();

        if ($request->wa_web_group_id) {
            $group = WaWebGroup::where('user_id', $user->id)->with('customers')->find($request->wa_web_group_id);
            if ($group) {
                $recipients = $group->customers->map(fn ($c) => ['phone' => $c->phone, 'name' => $c->name]);
            }
        }
        if ($request->filled('numbers')) {
            foreach (preg_split('/[\r\n,;]+/', $request->numbers) as $raw) {
                $phone = preg_replace('/\D+/', '', trim($raw));
                if ($phone) {
                    $recipients->push(['phone' => $phone, 'name' => $phone]);
                }
            }
        }

        $recipients = $recipients->unique('phone')->values();
        if ($recipients->isEmpty()) {
            $notify[] = ['error', 'Please select a group or enter recipient numbers.'];
            return back()->withNotify($notify);
        }

        $type      = 'text';
        $mediaPath = null;
        if ($request->hasFile('media')) {
            $file      = $request->file('media');
            $mime      = $file->getMimeType();
            $mediaPath = 'storage/' . $file->store('wa_web/campaigns', 'public');
            $type      = str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'audio/') ? 'audio' : 'document'));
        }

        $campaign = WaWebCampaign::create([
            'user_id'       => $user->id,
            'wa_device_id'  => $device->id,
            'title'         => $request->title,
            'message_type'  => $type,
            'body'          => $request->message,
            'media_path'    => $mediaPath,
            'delay_min_sec' => $request->delay_min_sec,
            'delay_max_sec' => $request->delay_max_sec,
            'scheduled_at'  => $request->scheduled_at,
            'status'        => 'queued',
            'total_count'   => $recipients->count(),
        ]);

        foreach ($recipients as $rec) {
            WaWebCampaignItem::create([
                'wa_web_campaign_id' => $campaign->id,
                'recipient_phone'    => $rec['phone'],
                'recipient_name'     => $rec['name'],
                'status'             => 'pending',
            ]);
        }

        decrementFeature($user, 'wa_web_campaign_limit');

        $notify[] = ['success', 'Campaign scheduled successfully.'];
        return to_route('user.wa_web.campaigns.index')->withNotify($notify);
    }

    public function report($id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->with('device')->findOrFail($id);
        $items    = $campaign->items()->latest()->paginate(getPaginate());
        $pageTitle = 'Campaign Report - ' . $campaign->title;

        return view('Template::user.wa_web.campaigns.report', compact('pageTitle', 'campaign', 'items'));
    }

    public function toggle($id)
    {
        $user     = getParentUser();
        $campaign = WaWebCampaign::where('user_id', $user->id)->findOrFail($id);

        if ($campaign->status === 'paused') {
            $campaign->status = 'queued';
        } elseif (in_array($campaign->status, ['queued', 'processing'], true)) {
            $campaign->status = 'paused';
        }
        $campaign->save();

        $notify[] = ['success', 'Campaign status updated.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebCampaign::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Campaign deleted.'];
        return back()->withNotify($notify);
    }
}
