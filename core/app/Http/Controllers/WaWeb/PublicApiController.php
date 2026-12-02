<?php

namespace App\Http\Controllers\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WaWeb\WaWebApp;
use App\Models\WaWeb\WaWebAppLog;
use App\Services\WaWeb\BaileysClient;
use Illuminate\Http\Request;

class PublicApiController extends Controller
{
    public function sendMessage(Request $request)
    {
        $request->validate([
            'appkey'  => 'required|string',
            'authkey' => 'required|string',
            'to'      => 'required|string',
            'message' => 'required_without:file|nullable|string',
            'file'    => 'nullable|url',
            'type'    => 'nullable|in:text,image,video,audio,document',
        ]);

        $app = WaWebApp::where('app_key', $request->appkey)
            ->where('auth_key', $request->authkey)
            ->where('status', true)
            ->with('device')
            ->first();

        if (!$app) {
            return response()->json(['status' => false, 'message' => 'Invalid or inactive app credentials.'], 401);
        }

        $owner = User::active()->find($app->user_id);
        if (!$owner || !$owner->wa_web_available || !userSubscriptionExpiredCheck($owner)) {
            return response()->json(['status' => false, 'message' => 'Active WhatsApp Web subscription required.'], 403);
        }

        $device = $app->device;
        if (!$device || !$device->isAuthenticated()) {
            return response()->json(['status' => false, 'message' => 'Linked device is disconnected.'], 422);
        }

        $phone = preg_replace('/\D+/', '', $request->to);
        $type  = $request->file ? ($request->type ?: 'document') : 'text';

        try {
            $payload = BaileysClient::formatMessagePayload($type, $request->message, $request->file);
            $result  = (new BaileysClient())->sendMessage($device->session_id, $phone, $payload);

            WaWebAppLog::create([
                'wa_web_app_id'    => $app->id,
                'recipient_phone'  => $phone,
                'message'          => $request->message,
                'status'           => 'sent',
                'response_payload' => json_encode($result),
            ]);

            return response()->json(['status' => true, 'message' => 'Message sent successfully.', 'data' => $result]);
        } catch (\Throwable $e) {
            WaWebAppLog::create([
                'wa_web_app_id'    => $app->id,
                'recipient_phone'  => $phone,
                'message'          => $request->message,
                'status'           => 'failed',
                'response_payload' => $e->getMessage(),
            ]);

            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }
}
