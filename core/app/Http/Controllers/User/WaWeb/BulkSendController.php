<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebBulkSendLog;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebGroup;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\BaileysClient;
use Illuminate\Http\Request;

class BulkSendController extends Controller
{
    public function index()
    {
        $pageTitle = 'Instant Bulk Send Logs';
        $user      = getParentUser();
        $logs      = WaWebBulkSendLog::where('user_id', $user->id)->with('device')->latest()->paginate(getPaginate());

        return view('Template::user.wa_web.bulk_send.index', compact('pageTitle', 'logs'));
    }

    public function create()
    {
        $pageTitle = 'Instant Bulk Message';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $groups    = WaWebGroup::where('user_id', $user->id)->withCount('customers')->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->latest()->get();

        return view('Template::user.wa_web.bulk_send.create', compact('pageTitle', 'devices', 'groups', 'templates'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'wa_device_id'   => 'required|integer',
            'title'          => 'nullable|string|max:150',
            'wa_web_group_id'=> 'nullable|integer',
            'numbers'        => 'nullable|string',
            'message'        => 'nullable|string',
            'media'          => 'nullable|file|max:16384',
            'delay_min_sec'  => 'required|integer|min:1|max:60',
            'delay_max_sec'  => 'required|integer|gte:delay_min_sec|max:120',
        ]);

        $user   = getParentUser();
        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);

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
            $notify[] = ['error', 'Please select a group or enter at least one phone number.'];
            return back()->withNotify($notify);
        }

        $type     = 'text';
        $mediaUrl = null;
        $fileName = null;
        if ($request->hasFile('media')) {
            $file     = $request->file('media');
            $mime     = $file->getMimeType();
            $fileName = $file->getClientOriginalName();
            $stored   = $file->store('wa_web/outbound', 'public');
            $mediaUrl = url('storage/' . $stored);
            $type     = str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'audio/') ? 'audio' : 'document'));
        }

        $client = new BaileysClient();
        $sent   = 0;
        $failed = 0;

        @set_time_limit(300);

        foreach ($recipients as $idx => $rec) {
            if ($idx > 0) {
                sleep(random_int((int) $request->delay_min_sec, (int) $request->delay_max_sec));
            }
            $text = str_replace(['{{name}}', '{{phone}}'], [$rec['name'], $rec['phone']], (string) $request->message);
            try {
                $payload = BaileysClient::formatMessagePayload($type, $text, $mediaUrl, $fileName);
                $client->sendMessage($device->session_id, $rec['phone'], $payload);
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        WaWebBulkSendLog::create([
            'user_id'      => $user->id,
            'wa_device_id' => $device->id,
            'title'        => $request->title ?: 'Instant Bulk #' . now()->format('YmdHis'),
            'total'        => $recipients->count(),
            'sent'         => $sent,
            'failed'       => $failed,
            'status'       => $failed === $recipients->count() ? 'failed' : 'completed',
            'payload'      => ['type' => $type, 'delay_min' => $request->delay_min_sec, 'delay_max' => $request->delay_max_sec],
        ]);

        $notify[] = ['success', "Bulk send completed: {$sent} sent, {$failed} failed."];
        return to_route('user.wa_web.bulk_send.index')->withNotify($notify);
    }
}
