<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Web Local Templates';
        $user      = getParentUser();
        $templates = WaWebTemplate::where('user_id', $user->id)->latest()->paginate(getPaginate());

        return view('Template::user.wa_web.templates.index', compact('pageTitle', 'templates'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'id'    => 'nullable|integer',
            'title' => 'required|string|max:120',
            'type'  => 'required|in:text,image,video,audio,document',
            'body'  => 'nullable|string',
            'media' => 'nullable|file|max:16384',
        ]);

        $user     = getParentUser();
        $template = $request->id
            ? WaWebTemplate::where('user_id', $user->id)->findOrFail($request->id)
            : new WaWebTemplate(['user_id' => $user->id]);

        if ($request->hasFile('media')) {
            $stored               = $request->file('media')->store('wa_web/templates', 'public');
            $template->media_path = 'storage/' . $stored;
        }

        $template->title = $request->title;
        $template->type  = $request->type;
        $template->body  = $request->body;
        $template->save();

        $notify[] = ['success', 'Template saved successfully.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebTemplate::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Template deleted successfully.'];
        return back()->withNotify($notify);
    }
}
