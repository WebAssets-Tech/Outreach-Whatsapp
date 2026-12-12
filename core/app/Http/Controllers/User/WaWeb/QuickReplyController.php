<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebQuickReply;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Http\Request;

class QuickReplyController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Quick Replies';
        $user      = getParentUser();

        $search   = trim((string) $request->search);
        $deviceId = $request->input('device_id');

        $quickReplies = WaWebQuickReply::where('user_id', $user->id)
            ->with('device')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('message', 'like', "%{$search}%");
                });
            })
            ->when($deviceId, fn ($q) => $q->where('wa_device_id', $deviceId))
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        $devices   = WaDevice::where('user_id', $user->id)->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->where('status', 'active')->latest()->get();

        return view('Template::user.wa_web.quick_replies.index', compact(
            'pageTitle',
            'quickReplies',
            'devices',
            'templates',
            'search',
            'deviceId'
        ));
    }

    public function jsonList(Request $request)
    {
        $user     = getParentUser();
        $deviceId = $request->integer('device_id');

        $items = WaWebQuickReply::where('user_id', $user->id)
            ->when($deviceId, function ($q) use ($deviceId) {
                $q->where(function ($sub) use ($deviceId) {
                    $sub->where('wa_device_id', $deviceId)->orWhereNull('wa_device_id');
                });
            })
            ->latest()
            ->get()
            ->map(fn ($qr) => [
                'id'           => $qr->id,
                'title'        => $qr->title,
                'message'      => $qr->message,
                'type'         => $qr->type ?: 'text',
                'wa_device_id' => $qr->wa_device_id,
                'meta'         => $qr->meta,
            ]);

        return response()->json(['success' => true, 'quick_replies' => $items]);
    }

    public function store(Request $request)
    {
        $user = getParentUser();
        $data = $this->validatePayload($request, $user->id);

        WaWebQuickReply::create(array_merge($data, ['user_id' => $user->id]));

        $notify[] = ['success', 'Quick reply added successfully.'];
        return back()->withNotify($notify);
    }

    public function update(Request $request, $id)
    {
        $user = getParentUser();
        $qr   = WaWebQuickReply::where('user_id', $user->id)->findOrFail($id);
        $data = $this->validatePayload($request, $user->id);

        $qr->update($data);

        $notify[] = ['success', 'Quick reply updated successfully.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebQuickReply::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Quick reply deleted.'];
        return back()->withNotify($notify);
    }

    private function validatePayload(Request $request, int $userId): array
    {
        $type = (string) $request->input('type', 'text');

        $request->validate([
            'wa_device_id' => 'nullable|integer',
            'title'        => 'required|string|max:120',
            'type'         => 'nullable|in:text,template',
            'template_id'  => $type === 'template' ? 'required|integer' : 'nullable|integer',
            'message'      => $type === 'text' ? 'required|string' : 'nullable|string',
        ]);

        $message = (string) $request->input('message', '');
        $meta    = [];

        if ($type === 'template' && $request->filled('template_id')) {
            $tpl     = WaWebTemplate::where('user_id', $userId)->findOrFail($request->template_id);
            $message = $tpl->body ?: ('[' . strtoupper($tpl->type) . '] ' . $tpl->title);
            $meta    = ['template_id' => $tpl->id, 'template_type' => $tpl->type];
        }

        return [
            'wa_device_id' => $request->wa_device_id ?: null,
            'title'        => trim((string) $request->title),
            'type'         => $type,
            'message'      => $message,
            'meta'         => $meta,
        ];
    }
}
