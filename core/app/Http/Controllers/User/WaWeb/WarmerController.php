<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WaWeb\CronController;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebWarmer;
use App\Models\WaWeb\WaWebWarmerLog;
use App\Services\WaWeb\BaileysClient;
use Illuminate\Http\Request;

class WarmerController extends Controller
{
    public function index()
    {
        $pageTitle = 'WhatsApp Number Warmer';
        $user      = getParentUser();
        $warmers   = WaWebWarmer::where('user_id', $user->id)->withCount('logs')->latest()->paginate(getPaginate());
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();

        return view('Template::user.wa_web.warmer.index', compact('pageTitle', 'warmers', 'devices'));
    }

    public function show($id)
    {
        $user      = getParentUser();
        $warmer    = WaWebWarmer::where('user_id', $user->id)->findOrFail($id);
        $devices   = WaDevice::where('user_id', $user->id)->whereIn('id', $warmer->device_ids ?? [])->get();
        $logs      = $warmer->logs()->with(['senderDevice', 'receiverDevice'])->latest()->paginate(getPaginate());
        $pageTitle = 'Warmer Details & Q&A Studio - ' . $warmer->title;

        return view('Template::user.wa_web.warmer.show', compact('pageTitle', 'warmer', 'devices', 'logs'));
    }

    public function store(Request $request)
    {
        $data = $this->validateWarmer($request);
        $user = getParentUser();

        $warmer = WaWebWarmer::create(array_merge($data, [
            'user_id'   => $user->id,
            'is_active' => true,
        ]));

        $notify[] = ['success', 'Warmer schedule created successfully.'];
        return to_route('user.wa_web.warmer.show', $warmer->id)->withNotify($notify);
    }

    public function update(Request $request, $id)
    {
        $user   = getParentUser();
        $warmer = WaWebWarmer::where('user_id', $user->id)->findOrFail($id);
        $data   = $this->validateWarmer($request);

        $warmer->update($data);

        $notify[] = ['success', 'Warmer schedule updated successfully.'];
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

    /**
     * Execute one interactive Q&A step or random warm-up message between two selected devices.
     */
    public function runStep(Request $request, $id)
    {
        $request->validate([
            'sender_device_id'   => 'required|integer',
            'receiver_device_id' => 'required|integer|different:sender_device_id',
            'message'            => 'required|string|max:1000',
        ]);

        $user     = getParentUser();
        $warmer   = WaWebWarmer::where('user_id', $user->id)->findOrFail($id);
        $sender   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->sender_device_id);
        $receiver = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->whereNotNull('phone_number')->findOrFail($request->receiver_device_id);

        try {
            (new BaileysClient())->sendMessage($sender->session_id, $receiver->phone_number, ['text' => $request->message]);
            $warmer->increment('sent_today');
            $warmer->update(['last_run_at' => now()]);

            $log = WaWebWarmerLog::create([
                'wa_web_warmer_id'   => $warmer->id,
                'sender_device_id'   => $sender->id,
                'receiver_device_id' => $receiver->id,
                'message'            => $request->message,
                'status'             => 'sent',
            ]);

            return response()->json([
                'success' => true,
                'log'     => [
                    'sender'   => $sender->title,
                    'receiver' => $receiver->title,
                    'message'  => $log->message,
                    'status'   => 'sent',
                    'time'     => now()->format('H:i:s'),
                ],
            ]);
        } catch (\Throwable $e) {
            WaWebWarmerLog::create([
                'wa_web_warmer_id'   => $warmer->id,
                'sender_device_id'   => $sender->id,
                'receiver_device_id' => $receiver->id,
                'message'            => $request->message,
                'status'             => 'failed',
                'error_message'      => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function destroy($id)
    {
        $user   = getParentUser();
        $warmer = WaWebWarmer::where('user_id', $user->id)->findOrFail($id);
        $warmer->logs()->delete();
        $warmer->delete();

        $notify[] = ['success', 'Warmer deleted.'];
        return to_route('user.wa_web.warmer.index')->withNotify($notify);
    }

    private function validateWarmer(Request $request): array
    {
        $request->validate([
            'title'            => 'required|string|max:150',
            'device_ids'       => 'required|array|min:2',
            'messages_text'    => 'nullable|string',
            'dataset_text'     => 'nullable|string',
            'interval_minutes' => 'required|integer|min:1',
            'daily_limit'      => 'required|integer|min:1',
        ]);

        $messages = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $request->messages_text))));
        $dataset  = [];

        if ($request->filled('dataset_text')) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $request->dataset_text) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (str_contains($line, '|')) {
                    [$q, $a] = array_pad(explode('|', $line, 2), 2, '');
                    $q       = trim($q);
                    $a       = trim($a);
                    if ($q !== '' && $a !== '') {
                        $dataset[] = ['question' => $q, 'answer' => $a];
                    }
                }
            }
        }

        if ($messages === [] && $dataset === []) {
            abort(422, 'Provide warm-up messages or Q|A conversation pairs.');
        }

        return [
            'title'            => trim((string) $request->title),
            'device_ids'       => array_map('intval', $request->device_ids),
            'messages_json'    => $messages ?: array_column($dataset, 'question'),
            'dataset'          => $dataset,
            'interval_minutes' => (int) $request->interval_minutes,
            'daily_limit'      => (int) $request->daily_limit,
        ];
    }
}
