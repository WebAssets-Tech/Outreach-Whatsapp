<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAutoReply;
use Illuminate\Http\Request;

class AutoReplyController extends Controller
{
    public function index()
    {
        $pageTitle   = 'WhatsApp Web Auto Replies';
        $user        = getParentUser();
        $autoReplies = WaWebAutoReply::where('user_id', $user->id)->with('device')->latest()->paginate(getPaginate());
        $devices     = WaDevice::where('user_id', $user->id)->get();

        return view('Template::user.wa_web.auto_replies.index', compact('pageTitle', 'autoReplies', 'devices'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'wa_device_id' => 'nullable|integer',
            'keyword'      => 'required|string|max:150',
            'match_type'   => 'required|in:exact,contains',
            'reply_text'   => 'required|string',
            'media'        => 'nullable|file|max:10240',
        ]);

        $user      = getParentUser();
        $mediaPath = null;
        if ($request->hasFile('media')) {
            $mediaPath = 'storage/' . $request->file('media')->store('wa_web/auto_replies', 'public');
        }

        WaWebAutoReply::create([
            'user_id'      => $user->id,
            'wa_device_id' => $request->wa_device_id ?: null,
            'keyword'      => $request->keyword,
            'match_type'   => $request->match_type,
            'reply_text'   => $request->reply_text,
            'media_path'   => $mediaPath,
            'is_active'    => true,
        ]);

        $notify[] = ['success', 'Auto-reply rule saved.'];
        return back()->withNotify($notify);
    }

    public function toggle($id)
    {
        $user = getParentUser();
        $rule = WaWebAutoReply::where('user_id', $user->id)->findOrFail($id);
        $rule->update(['is_active' => !$rule->is_active]);

        $notify[] = ['success', 'Auto-reply status updated.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebAutoReply::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Auto-reply deleted.'];
        return back()->withNotify($notify);
    }
}
