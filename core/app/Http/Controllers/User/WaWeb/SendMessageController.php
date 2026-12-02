<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\BaileysClient;
use Illuminate\Http\Request;

class SendMessageController extends Controller
{
    public function create()
    {
        $pageTitle = 'Instant Single Message';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $customers = WaWebCustomer::where('user_id', $user->id)->latest()->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->latest()->get();

        return view('Template::user.wa_web.messages.send', compact('pageTitle', 'devices', 'customers', 'templates'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'wa_device_id' => 'required|integer',
            'phone'        => 'required|string|max:40',
            'message'      => 'nullable|string',
            'media'        => 'nullable|file|max:16384',
        ]);

        if (!$request->filled('message') && !$request->hasFile('media')) {
            $notify[] = ['error', 'Please enter a message or attach a media file.'];
            return back()->withNotify($notify);
        }

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);
        $phone  = preg_replace('/\D+/', '', $request->phone);

        $type      = 'text';
        $mediaPath = null;
        $mediaUrl  = null;
        $fileName  = null;

        if ($request->hasFile('media')) {
            $file      = $request->file('media');
            $mime      = $file->getMimeType();
            $fileName  = $file->getClientOriginalName();
            $stored    = $file->store('wa_web/outbound', 'public');
            $mediaPath = 'storage/' . $stored;
            $mediaUrl  = url($mediaPath);
            $type      = str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'audio/') ? 'audio' : 'document'));
        }

        try {
            $payload = BaileysClient::formatMessagePayload($type, $request->message, $mediaUrl, $fileName);
            $sent    = (new BaileysClient())->sendMessage($device->session_id, $phone, $payload);

            $chat = WaWebChat::firstOrCreate(
                ['wa_device_id' => $device->id, 'jid' => $phone . '@s.whatsapp.net'],
                ['user_id' => $user->id, 'phone_number' => $phone, 'name' => '+' . $phone]
            );

            WaWebMessage::create([
                'wa_device_id'        => $device->id,
                'wa_web_chat_id'      => $chat->id,
                'whatsapp_message_id' => $sent['message']['key']['id'] ?? null,
                'direction'           => 'out',
                'type'                => $type,
                'body'                => $request->message,
                'media_path'          => $mediaPath,
                'status'              => 'sent',
                'sent_at'             => now(),
            ]);
            $chat->update(['last_message_at' => now()]);

            $notify[] = ['success', 'Message sent immediately via WhatsApp Web.'];
        } catch (\Throwable $e) {
            $notify[] = ['error', $e->getMessage()];
        }

        return back()->withNotify($notify);
    }
}
