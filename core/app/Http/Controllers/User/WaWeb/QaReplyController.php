<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebQaReply;
use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Http\Request;

class QaReplyController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'Q&A Knowledge Datasets';
        $user      = getParentUser();
        $search    = trim((string) $request->search);

        $qaReplies = WaWebQaReply::where('user_id', $user->id)
            ->with(['device', 'template'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('question', 'like', "%{$search}%")
                        ->orWhere('answer_text', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('priority')
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        $devices   = WaDevice::where('user_id', $user->id)->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->where('status', 'active')->latest()->get();

        return view('Template::user.wa_web.qa_replies.index', compact('pageTitle', 'qaReplies', 'devices', 'templates', 'search'));
    }

    public function store(Request $request)
    {
        $user = getParentUser();
        $data = $this->validateQa($request, $user->id);

        WaWebQaReply::create(array_merge($data, [
            'user_id'   => $user->id,
            'is_active' => true,
        ]));

        $notify[] = ['success', 'Q&A entry added to knowledge base.'];
        return back()->withNotify($notify);
    }

    public function update(Request $request, $id)
    {
        $user = getParentUser();
        $qa   = WaWebQaReply::where('user_id', $user->id)->findOrFail($id);
        $data = $this->validateQa($request, $user->id);

        $qa->update($data);

        $notify[] = ['success', 'Q&A entry updated.'];
        return back()->withNotify($notify);
    }

    public function toggle($id)
    {
        $user = getParentUser();
        $qa   = WaWebQaReply::where('user_id', $user->id)->findOrFail($id);
        $qa->update(['is_active' => !$qa->is_active]);

        $notify[] = ['success', 'Q&A status toggled.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user = getParentUser();
        WaWebQaReply::where('user_id', $user->id)->findOrFail($id)->delete();

        $notify[] = ['success', 'Q&A entry deleted.'];
        return back()->withNotify($notify);
    }

    private function validateQa(Request $request, int $userId): array
    {
        $msgType = (string) $request->input('message_type', 'text');

        $request->validate([
            'wa_device_id' => 'nullable|integer',
            'question'     => 'required|string|max:255',
            'match_type'   => 'required|in:exact,contains',
            'message_type' => 'required|in:text,template',
            'template_id'  => $msgType === 'template' ? 'required|integer' : 'nullable|integer',
            'answer_text'  => $msgType === 'text' ? 'required|string' : 'nullable|string',
            'priority'     => 'nullable|integer|min:0|max:100',
        ]);

        $tplId  = null;
        $answer = (string) $request->input('answer_text', '');
        if ($msgType === 'template') {
            $tpl    = WaWebTemplate::where('user_id', $userId)->findOrFail($request->template_id);
            $tplId  = $tpl->id;
            $answer = $tpl->body ?: ('[' . strtoupper($tpl->type) . '] ' . $tpl->title);
        }

        return [
            'wa_device_id' => $request->wa_device_id ?: null,
            'question'     => trim((string) $request->question),
            'match_type'   => $request->match_type,
            'message_type' => $msgType,
            'template_id'  => $tplId,
            'answer_text'  => $answer,
            'priority'     => (int) $request->input('priority', 0),
        ];
    }
}
