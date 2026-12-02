<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WaWeb\WaWebWarmer;

class OverviewController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web Overview';
        $user      = getParentUser();

        $widget = [
            'total_devices'     => WaDevice::where('user_id', $user->id)->count(),
            'connected_devices' => WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->count(),
            'total_chats'       => WaWebChat::where('user_id', $user->id)->count(),
            'total_customers'   => WaWebCustomer::where('user_id', $user->id)->count(),
            'total_campaigns'   => WaWebCampaign::where('user_id', $user->id)->count(),
            'active_drips'      => WaWebDripCampaign::where('user_id', $user->id)->where('status', 'active')->count(),
            'active_warmers'    => WaWebWarmer::where('user_id', $user->id)->where('is_active', true)->count(),
            'messages_sent'     => WaWebMessage::whereHas('device', fn ($q) => $q->where('user_id', $user->id))
                ->where('direction', 'out')->count(),
        ];

        $recentDevices = WaDevice::where('user_id', $user->id)->latest()->take(5)->get();

        return view('Template::user.wa_web.overview', compact('pageTitle', 'user', 'widget', 'recentDevices'));
    }
}
