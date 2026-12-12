<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Services\WaWeb\BaileysClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DeviceController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web Devices';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->latest()->paginate(getPaginate(10));

        (new BaileysClient())->syncUserDevices($devices->getCollection());

        $baseDevices = WaDevice::where('user_id', $user->id);
        $deviceStats = [
            'total'         => (clone $baseDevices)->count(),
            'authenticated' => (clone $baseDevices)->where('status', 'authenticated')->count(),
            'connecting'    => (clone $baseDevices)->where('status', 'connecting')->count(),
            'disconnected'  => (clone $baseDevices)->where('status', 'disconnected')->count(),
        ];

        return view('Template::user.wa_web.devices.index', compact('pageTitle', 'devices', 'user', 'deviceStats'));
    }

    public function healthCheck()
    {
        $user    = getParentUser();
        $devices = WaDevice::where('user_id', $user->id)->latest()->get();

        $client        = new BaileysClient();
        $authenticated = 0;
        $reviving      = 0;
        $disconnected  = 0;
        $serverOnline  = true;

        foreach ($devices as $device) {
            if ($device->status === 'disconnected' && !$device->last_connected_at) {
                $disconnected++;
                continue;
            }
            if (!$client->syncOrReviveDevice($device)) {
                $serverOnline = false;
                break;
            }
            if ($device->status === 'authenticated') {
                $authenticated++;
            } elseif ($device->status === 'connecting') {
                $reviving++;
            } else {
                $disconnected++;
            }
        }

        $notify[] = $serverOnline
            ? ['success', "Health check done: {$authenticated} connected, {$reviving} reconnecting, {$disconnected} disconnected."]
            : ['error', 'WhatsApp Web server (Node/Baileys) is offline or unreachable. Start it and try again.'];

        return back()->withNotify($notify);
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'                  => 'required|string|max:120',
            'type_auth'              => 'required|in:qr,code',
            'phone_number'           => 'required_if:type_auth,code|nullable|string|max:30',
            'auto_sync_enabled'      => 'nullable|boolean',
            'sync_chats_limit'       => 'nullable|integer|min:1|max:50',
            'sync_download_messages' => 'nullable|boolean',
            'sync_messages_limit'    => 'nullable|integer|min:1|max:50',
        ]);

        $user = getParentUser();
        if (!featureAccessLimitCheck($user->wa_web_device_limit)) {
            return apiResponse('limit', 'error', ['You have reached your WhatsApp Web device limit. Please upgrade your plan.']);
        }

        $sessionId = 'wa_u' . $user->id . '_' . Str::lower(Str::random(10));

        try {
            $res = (new BaileysClient())->createSession($sessionId, $request->type_auth, $request->phone_number);

            $device = WaDevice::create([
                'user_id'                => $user->id,
                'session_id'             => $sessionId,
                'title'                  => $request->title,
                'phone_number'           => $request->type_auth === 'code' ? preg_replace('/\D+/', '', (string) $request->phone_number) : null,
                'status'                 => 'connecting',
                'qr_code'                => $res['data']['qrcode'] ?? null,
                'pairing_code'           => $res['data']['code'] ?? null,
                'auto_sync_enabled'      => $request->boolean('auto_sync_enabled', false),
                'sync_chats_limit'       => (int) $request->input('sync_chats_limit', 5),
                'sync_download_messages' => $request->boolean('sync_download_messages', true),
                'sync_messages_limit'    => (int) $request->input('sync_messages_limit', 10),
            ]);

            decrementFeature($user, 'wa_web_device_limit');

            return apiResponse('device_created', 'success', ['Session initialized. Scan the QR code or enter the pairing code.'], [
                'device'       => $device,
                'qrcode'       => $device->qr_code,
                'pairing_code' => $device->pairing_code,
            ]);
        } catch (\Throwable $e) {
            return apiResponse('error', 'error', [$e->getMessage()]);
        }
    }

    public function updateSettings(Request $request, $id)
    {
        $request->validate([
            'auto_sync_enabled'      => 'nullable|boolean',
            'sync_chats_limit'       => 'required|integer|min:1|max:50',
            'sync_download_messages' => 'nullable|boolean',
            'sync_messages_limit'    => 'required|integer|min:1|max:50',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($id);

        $device->update([
            'auto_sync_enabled'      => $request->boolean('auto_sync_enabled', false),
            'sync_chats_limit'       => (int) $request->sync_chats_limit,
            'sync_download_messages' => $request->boolean('sync_download_messages', true),
            'sync_messages_limit'    => (int) $request->sync_messages_limit,
        ]);

        $notify[] = ['success', 'Device chat sync settings updated.'];
        return back()->withNotify($notify);
    }

    public function status($id)
    {
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($id);

        try {
            $client = new BaileysClient();
            $remote = $client->getSessionStatus($device->session_id);

            if (($remote['success'] ?? true) === false) {
                if (!$device->qr_code || $device->last_connected_at) {
                    $client->syncOrReviveDevice($device);
                } else {
                    $device->status  = 'disconnected';
                    $device->qr_code = null;
                    $device->save();
                }
            } else {
                $status = $remote['data']['status'] ?? $device->status;
                if (in_array($status, ['authenticated', 'connecting', 'disconnected'], true)) {
                    $device->status = $status;
                    if ($status === 'authenticated') {
                        $device->last_connected_at = $device->last_connected_at ?? now();
                        $device->qr_code           = null;
                        $device->pairing_code      = null;
                    } elseif ($status === 'disconnected') {
                        $device->qr_code = null;
                    }
                    $device->save();
                }
            }
        } catch (\Throwable $e) {
            // Keep last known status when server is momentarily unreachable
        }

        $qrCode = ($device->qr_code && str_starts_with($device->qr_code, 'data:image/')) ? $device->qr_code : null;

        return response()->json([
            'status'       => $device->status,
            'phone_number' => $device->phone_number,
            'push_name'    => $device->push_name,
            'qr_code'      => $qrCode,
        ]);
    }

    public function restart(Request $request, $id)
    {
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($id);

        try {
            $res      = (new BaileysClient())->restartSession($device->session_id);
            $hasCreds = (bool) ($res['data']['hasCredentials'] ?? false);

            $device->status       = 'connecting';
            $device->qr_code      = null;
            $device->pairing_code = null;
            $device->save();

            $msg = $hasCreds
                ? 'Reconnecting your existing WhatsApp session...'
                : 'Session restart initiated. Generating QR code...';

            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('device_restarted', 'success', [$msg], [
                    'device'          => $device,
                    'has_credentials' => $hasCreds,
                ]);
            }

            $notify[] = ['success', $msg];
            return back()->withNotify($notify)
                ->with('poll_device_id', $device->id)
                ->with('poll_has_creds', $hasCreds);
        } catch (\Throwable $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return apiResponse('error', 'error', [$e->getMessage()]);
            }

            $notify[] = ['error', $e->getMessage()];
            return back()->withNotify($notify);
        }
    }

    public function logout(Request $request, $id)
    {
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($id);

        try {
            (new BaileysClient())->deleteSession($device->session_id);
        } catch (\Throwable $e) {
            // Proceed to mark disconnected locally even if socket already closed
        }

        $device->update([
            'status'       => 'disconnected',
            'qr_code'      => null,
            'pairing_code' => null,
        ]);

        $msg = 'Device logged out from WhatsApp Web.';
        if ($request->expectsJson() || $request->ajax()) {
            return apiResponse('logged_out', 'success', [$msg]);
        }

        $notify[] = ['success', $msg];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->findOrFail($id);

        try {
            (new BaileysClient())->deleteSession($device->session_id);
        } catch (\Throwable $e) {
            // Proceed to remove DB record even if socket already closed
        }

        DB::transaction(fn () => $device->delete());

        $notify[] = ['success', 'Device disconnected and deleted along with all synced chats.'];
        return back()->withNotify($notify);
    }
}
