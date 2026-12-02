<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaWebQuickReply;
use Illuminate\Http\Request;

class QuickReplyController extends Controller
{
    public function index()
    {
        $pageTitle    = 'WhatsApp Web Quick Replies';
        $user         = getParentUser();
        $quickReplies = WaWebQuickReply::where('user_id', $user->id)->latest()->paginate(getPaginate());

        return view('Template::user.wa_web.quick_replies.index', compact('pageTitle', 'quickReplies'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'   => 'required|string|max:120',
            'message' => 'required|string',
        ]);

        $user = getParentUser();
        WaWebQuickReply::create([
            'user_id' => $user->id,
            'title'   => $request->title,
            'message' => $request->message,
        ]);

        $notify[] = ['success', 'Quick reply added.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebQuickReply::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Quick reply deleted.'];
        return back()->withNotify($notify);
    }
}
