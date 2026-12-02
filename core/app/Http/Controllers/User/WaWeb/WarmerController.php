<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WaWeb\CronController;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebWarmer;
use Illuminate\Http\Request;

class WarmerController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Number Warmer';
        $user      = getParentUser();
        $warmers   = WaWebWarmer::where('user_id', $user->id)->latest()->paginate(getPaginate());
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();

        return view('Template::user.wa_web.warmer.index', compact('pageTitle', 'warmers', 'devices'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'            => 'required|string|max:150',
            'device_ids'       => 'required|array|min:2',
            'messages_text'    => 'required|string',
            'interval_minutes' => 'required|integer|min:1',
            'daily_limit'      => 'required|integer|min:1',
        ]);

        $user     = getParentUser();
        $messages = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $request->messages_text))));

        WaWebWarmer::create([
            'user_id'          => $user->id,
            'title'            => $request->title,
            'device_ids'       => array_map('intval', $request->device_ids),
            'messages_json'    => $messages,
            'interval_minutes' => $request->interval_minutes,
            'daily_limit'      => $request->daily_limit,
            'is_active'        => true,
        ]);

        $notify[] = ['success', 'Warmer schedule created successfully.'];
        return back()->withNotify($notify);
    }

    public function toggle($id)
    {
        $user   = getParentUser();
        $warmer = WaWebWarmer::where('user_id', $user->id)->findOrFail($id);
        $warmer->update(['is_active' => !$warmer->is_active]);

        $notify[] = ['success', 'Warmer status updated.'];
        return back()->withNotify($notify);
    }

    public function runNow($id)
    {
        $user   = getParentUser();
        $warmer = WaWebWarmer::where('user_id', $user->id)->findOrFail($id);
        (new CronController())->executeWarmer($warmer);

        $notify[] = ['success', 'Warmer round executed.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebWarmer::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Warmer deleted.'];
        return back()->withNotify($notify);
    }
}
