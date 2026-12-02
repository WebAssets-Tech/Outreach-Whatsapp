<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WaWeb\CronController;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Http\Request;

class DripCampaignController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web Drip Campaigns';
        $user      = getParentUser();
        $drips     = WaWebDripCampaign::where('user_id', $user->id)->with('device')->withCount('items')->latest()->paginate(getPaginate());

        return view('Template::user.wa_web.drip_campaigns.index', compact('pageTitle', 'drips'));
    }

    public function create()
    {
        $pageTitle = 'Create Drip Campaign';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $groups    = WaWebGroup::where('user_id', $user->id)->withCount('customers')->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->latest()->get();

        return view('Template::user.wa_web.drip_campaigns.create', compact('pageTitle', 'devices', 'groups', 'templates'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'          => 'required|string|max:150',
            'wa_device_id'   => 'required|integer',
            'wa_web_group_id'=> 'required|integer',
            'steps'          => 'required|array|min:1',
            'steps.*.delay_hours' => 'required|integer|min:0',
            'steps.*.message'     => 'required|string',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);
        $group  = WaWebGroup::where('user_id', $user->id)->with('customers')->findOrFail($request->wa_web_group_id);

        if ($group->customers->isEmpty()) {
            $notify[] = ['error', 'Selected group has no contacts.'];
            return back()->withNotify($notify);
        }

        $steps = array_values($request->steps);
        $drip  = WaWebDripCampaign::create([
            'user_id'      => $user->id,
            'wa_device_id' => $device->id,
            'title'        => $request->title,
            'steps_json'   => $steps,
            'next_run_at'  => now()->addHours((int) ($steps[0]['delay_hours'] ?? 0)),
            'status'       => 'active',
        ]);

        foreach ($group->customers as $customer) {
            WaWebDripItem::create([
                'wa_web_drip_campaign_id' => $drip->id,
                'recipient_phone'         => $customer->phone,
                'recipient_name'          => $customer->name,
                'current_step'            => 0,
                'next_send_at'            => now()->addHours((int) ($steps[0]['delay_hours'] ?? 0)),
                'status'                  => 'pending',
            ]);
        }

        $notify[] = ['success', 'Drip campaign created successfully.'];
        return to_route('user.wa_web.drip.index')->withNotify($notify);
    }

    public function toggleStatus($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        $drip->status = $drip->status === 'active' ? 'paused' : 'active';
        $drip->save();

        $notify[] = ['success', 'Drip campaign status updated.'];
        return back()->withNotify($notify);
    }

    public function forceRun($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)->where('status', 'pending')->update(['next_send_at' => now()]);
        (new CronController())->dispatchDripCampaigns();

        $notify[] = ['success', 'Drip step dispatched immediately.'];
        return back()->withNotify($notify);
    }

    public function resendFailed($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        WaWebDripItem::where('wa_web_drip_campaign_id', $drip->id)->where('status', 'failed')->update([
            'status'       => 'pending',
            'next_send_at' => now(),
        ]);

        $notify[] = ['success', 'Failed recipients queued for retry.'];
        return back()->withNotify($notify);
    }

    public function stopBatch($id)
    {
        $user = getParentUser();
        $drip = WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id);
        $drip->update(['stop_batch' => true, 'status' => 'paused']);

        $notify[] = ['success', 'Drip batch stopped.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebDripCampaign::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Drip campaign deleted.'];
        return back()->withNotify($notify);
    }
}
