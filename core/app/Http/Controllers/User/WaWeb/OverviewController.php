<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebCampaign;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebDripCampaign;
use App\Models\WaWeb\WaWebDripItem;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WaWeb\WaWebTemplate;
use App\Models\WaWeb\WaWebWarmer;
use Carbon\Carbon;
use Illuminate\Http\Request;

class OverviewController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Overview';
        $user      = getParentUser();
        $days      = in_array((int) $request->days, [7, 14, 30], true) ? (int) $request->days : 7;

        $deviceIds = WaDevice::where('user_id', $user->id)->pluck('id')->all();

        $widget = [
            'total_devices'     => count($deviceIds),
            'connected_devices' => WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->count(),
            'total_chats'       => WaWebChat::where('user_id', $user->id)->count(),
            'total_customers'   => WaWebCustomer::where('user_id', $user->id)->count(),
            'total_campaigns'   => WaWebCampaign::where('user_id', $user->id)->count(),
            'total_templates'   => WaWebTemplate::where('user_id', $user->id)->count(),
            'active_drips'      => WaWebDripCampaign::where('user_id', $user->id)->where('status', 'active')->count(),
            'active_warmers'    => WaWebWarmer::where('user_id', $user->id)->where('is_active', true)->count(),
            'messages_sent'     => $deviceIds ? WaWebMessage::whereIn('wa_device_id', $deviceIds)->where('direction', 'out')->count() : 0,
            'messages_inbound'  => $deviceIds ? WaWebMessage::whereIn('wa_device_id', $deviceIds)->where('direction', 'in')->count() : 0,
        ];

        $chartCategories = [];
        $outboundSeries  = [];
        $inboundSeries   = [];
        $dripSentSeries  = [];

        $startDate = now()->subDays($days - 1)->startOfDay();

        $msgDaily = $deviceIds
            ? WaWebMessage::whereIn('wa_device_id', $deviceIds)
                ->where('created_at', '>=', $startDate)
                ->selectRaw('DATE(created_at) as d, direction, COUNT(*) as cnt')
                ->groupBy('d', 'direction')
                ->get()
            : collect();

        $dripIds = WaWebDripCampaign::where('user_id', $user->id)->pluck('id')->all();
        $dripDaily = $dripIds
            ? WaWebDripItem::whereIn('wa_web_drip_campaign_id', $dripIds)
                ->whereIn('status', ['sent', 'sent_partial', 'completed'])
                ->where('sent_at', '>=', $startDate)
                ->selectRaw('DATE(sent_at) as d, COUNT(*) as cnt')
                ->groupBy('d')
                ->pluck('cnt', 'd')
            : collect();

        for ($i = $days - 1; $i >= 0; $i--) {
            $dateObj           = Carbon::now()->subDays($i);
            $dateKey           = $dateObj->format('Y-m-d');
            $chartCategories[] = $dateObj->format('M d');

            $outboundSeries[] = (int) $msgDaily->where('d', $dateKey)->where('direction', 'out')->sum('cnt');
            $inboundSeries[]  = (int) $msgDaily->where('d', $dateKey)->where('direction', 'in')->sum('cnt');
            $dripSentSeries[] = (int) ($dripDaily[$dateKey] ?? 0);
        }

        $recentDevices = WaDevice::where('user_id', $user->id)->latest()->take(5)->get();
        $activeDrips   = WaWebDripCampaign::where('user_id', $user->id)
            ->whereIn('status', ['active', 'paused'])
            ->withCount([
                'items',
                'items as sent_count' => fn ($q) => $q->whereIn('status', ['sent', 'completed']),
            ])
            ->latest()
            ->take(5)
            ->get();

        return view('Template::user.wa_web.overview', compact(
            'pageTitle',
            'user',
            'days',
            'widget',
            'chartCategories',
            'outboundSeries',
            'inboundSeries',
            'dripSentSeries',
            'recentDevices',
            'activeDrips'
        ));
    }
}
