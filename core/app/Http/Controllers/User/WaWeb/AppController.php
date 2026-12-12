<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebApp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AppController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web My Apps (API)';
        $user      = getParentUser();
        $apps      = WaWebApp::where('user_id', $user->id)->with('device')->withCount('logs')->latest()->paginate(getPaginate());
        $devices   = WaDevice::where('user_id', $user->id)->get();

        return view('Template::user.wa_web.apps.index', compact('pageTitle', 'apps', 'devices'));
    }

    public function show($id)
    {
        $user      = getParentUser();
        $app       = WaWebApp::where('user_id', $user->id)->with('device')->findOrFail($id);
        $pageTitle = 'API Integration Guide - ' . $app->name;

        return view('Template::user.wa_web.apps.show', compact('pageTitle', 'app'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'         => 'required|string|max:120',
            'wa_device_id' => 'required|integer',
            'webhook_url'  => 'nullable|url|max:255',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);

        WaWebApp::create([
            'user_id'      => $user->id,
            'wa_device_id' => $device->id,
            'name'         => trim((string) $request->name),
            'app_key'      => 'wa_app_' . Str::random(24),
            'auth_key'     => Str::random(32),
            'webhook_url'  => $request->webhook_url,
            'status'       => true,
        ]);

        $notify[] = ['success', 'App API credentials generated.'];
        return back()->withNotify($notify);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name'         => 'required|string|max:120',
            'wa_device_id' => 'required|integer',
            'webhook_url'  => 'nullable|url|max:255',
        ]);

        $user   = getParentUser();
        $app    = WaWebApp::where('user_id', $user->id)->findOrFail($id);
        $device = WaDevice::where('user_id', $user->id)->findOrFail($request->wa_device_id);

        $app->update([
            'name'         => trim((string) $request->name),
            'wa_device_id' => $device->id,
            'webhook_url'  => $request->webhook_url,
        ]);

        $notify[] = ['success', 'App configuration updated.'];
        return back()->withNotify($notify);
    }

    public function logs($id)
    {
        $user      = getParentUser();
        $app       = WaWebApp::where('user_id', $user->id)->findOrFail($id);
        $logs      = $app->logs()->latest()->paginate(getPaginate());
        $pageTitle = 'API Logs - ' . $app->name;

        return view('Template::user.wa_web.apps.logs', compact('pageTitle', 'app', 'logs'));
    }

    public function toggle($id)
    {
        $user = getParentUser();
        $app  = WaWebApp::where('user_id', $user->id)->findOrFail($id);
        $app->update(['status' => !$app->status]);

        $notify[] = ['success', 'App status updated.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        $app  = WaWebApp::where('user_id', $user->id)->findOrFail($id);
        $app->logs()->delete();
        $app->delete();

        $notify[] = ['success', 'App deleted.'];
        return back()->withNotify($notify);
    }
}
