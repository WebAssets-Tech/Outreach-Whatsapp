<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebAutoReply;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use Illuminate\Http\Request;

class AutoReplyController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Auto Replies';
        $user      = getParentUser();

        $baseQuery = WaWebAutoReply::where('user_id', $user->id);
        $stats     = [
            'total'    => (clone $baseQuery)->count(),
            'active'   => (clone $baseQuery)->where('is_active', true)->count(),
            'inactive' => (clone $baseQuery)->where('is_active', false)->count(),
        ];

        $search   = trim((string) $request->search);
        $deviceId = $request->input('device_id');
        $status   = trim((string) $request->status);

        $autoReplies = (clone $baseQuery)
            ->with(['device', 'template'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('keyword', 'like', "%{$search}%")
                        ->orWhere('reply_text', 'like', "%{$search}%");
                });
            })
            ->when($deviceId, fn ($q) => $q->where('wa_device_id', $deviceId))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        $devices = WaDevice::where('user_id', $user->id)->get();

        return view('Template::user.wa_web.auto_replies.index', compact(
            'pageTitle',
            'autoReplies',
            'devices',
            'stats',
            'search',
            'deviceId',
            'status'
        ));
    }

    public function create()
    {
        $pageTitle = 'Create Auto Reply Rule';
        $user      = getParentUser();
        $rule      = new WaWebAutoReply([
            'match_type'   => 'contains',
            'message_type' => 'text',
            'is_active'    => true,
        ]);

        return view('Template::user.wa_web.auto_replies.create', array_merge(
            compact('pageTitle', 'rule'),
            $this->lookups($user->id)
        ));
    }

    public function store(Request $request)
    {
        $user = getParentUser();
        $data = $this->validateAndCompile($request, $user->id);

        WaWebAutoReply::create(array_merge($data, [
            'user_id'   => $user->id,
            'is_active' => $request->boolean('is_active', true),
        ]));

        $notify[] = ['success', 'Auto-reply rule saved successfully.'];
        return to_route('user.wa_web.auto_replies.index')->withNotify($notify);
    }

    public function edit($id)
    {
        $user      = getParentUser();
        $rule      = WaWebAutoReply::where('user_id', $user->id)->findOrFail($id);
        $pageTitle = 'Edit Auto Reply Rule';

        return view('Template::user.wa_web.auto_replies.edit', array_merge(
            compact('pageTitle', 'rule'),
            $this->lookups($user->id)
        ));
    }

    public function update(Request $request, $id)
    {
        $user = getParentUser();
        $rule = WaWebAutoReply::where('user_id', $user->id)->findOrFail($id);
        $data = $this->validateAndCompile($request, $user->id, $rule);

        $rule->update(array_merge($data, [
            'is_active' => $request->boolean('is_active', $rule->is_active),
        ]));

        $notify[] = ['success', 'Auto-reply rule updated successfully.'];
        return to_route('user.wa_web.auto_replies.index')->withNotify($notify);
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
        $rule = WaWebAutoReply::where('user_id', $user->id)->findOrFail($id);
        MediaStorage::delete($rule->media_path);
        MediaStorage::delete($rule->meta['media_path'] ?? null);
        $rule->delete();

        $notify[] = ['success', 'Auto-reply deleted.'];
        return back()->withNotify($notify);
    }

    private function lookups(int $userId): array
    {
        $devices   = WaDevice::where('user_id', $userId)->orderBy('id')->get();
        $templates = WaWebTemplate::where('user_id', $userId)->where('status', 'active')->latest()->get();

        $templatesJson = $templates->mapWithKeys(fn ($t) => [
            $t->id => [
                'id'        => $t->id,
                'title'     => $t->title,
                'type'      => $t->type,
                'body'      => $t->body,
                'media_url' => $t->media_url,
                'meta'      => $t->resolvedMeta(),
            ],
        ]);

        return compact('devices', 'templates', 'templatesJson');
    }

    private function validateAndCompile(Request $request, int $userId, ?WaWebAutoReply $existing = null): array
    {
        $msgType = (string) $request->input('message_type', 'text');
        if (!$request->filled('message_type') && $request->hasFile('media')) {
            $msgType = MediaStorage::detectTypeFromMime($request->file('media')->getMimeType());
        }

        $rules = [
            'wa_device_id'  => 'nullable|integer',
            'keyword'       => 'nullable|string|max:150',
            'keywords_text' => 'nullable|string|max:1000',
            'keywords'      => 'nullable|array',
            'keywords.*'    => 'nullable|string|max:120',
            'match_type'    => 'required|in:exact,contains',
            'message_type'  => 'nullable|in:text,template,image,video,audio,document,location,poll',
            'template_id'   => $msgType === 'template' ? 'required|integer' : 'nullable|integer',
            'reply_text'    => 'nullable|string',
        ];

        if ($msgType !== 'template' && in_array($msgType, TemplatePayloadBuilder::SUPPORTED_TYPES, true)) {
            $hasExistingMedia = $existing && ($existing->message_type === $msgType) && (!empty($existing->meta['media_path']) || !empty($existing->media_path));
            $rules = array_merge($rules, TemplatePayloadBuilder::validationRules($msgType, !$hasExistingMedia && !$request->filled('reply_text')));
        }

        $request->validate($rules);

        // Parse keywords from keywords[], keywords_text, or legacy single keyword field
        $rawList = [];
        foreach ((array) $request->input('keywords', []) as $k) {
            $rawList[] = $k;
        }
        if ($request->filled('keywords_text')) {
            foreach (preg_split('/[\r\n,]+/', (string) $request->keywords_text) as $k) {
                $rawList[] = $k;
            }
        }
        if ($request->filled('keyword')) {
            foreach (explode(',', (string) $request->keyword) as $k) {
                $rawList[] = $k;
            }
        }

        $keywords = array_values(array_unique(array_filter(array_map('trim', $rawList), fn ($v) => $v !== '')));
        if ($keywords === []) {
            abort(422, 'At least one trigger keyword is required.');
        }

        $primaryKeyword = mb_substr(implode(', ', $keywords), 0, 150);

        $templateId = null;
        $replyText  = (string) $request->input('reply_text', '');
        $mediaPath  = $existing?->media_path;
        $meta       = $existing?->meta ?? [];

        if ($msgType === 'template') {
            $tpl        = WaWebTemplate::where('user_id', $userId)->findOrFail($request->template_id);
            $templateId = $tpl->id;
            $replyText  = $tpl->body ?: ('Template: ' . $tpl->title);
            $meta       = $tpl->resolvedMeta();
            $mediaPath  = $tpl->media_path;
        } else {
            // Merge legacy reply_text seamlessly
            if (!$request->filled('meta.body') && !$request->filled('meta.caption') && $replyText !== '') {
                $request->merge(['body' => $replyText]);
            }
            $existingMeta = $meta;
            if (empty($existingMeta['media_path']) && $mediaPath) {
                $existingMeta['media_path'] = $mediaPath;
            }
            $compiled  = TemplatePayloadBuilder::buildFromRequest($request, $msgType, 'auto_replies', $userId, $existingMeta);
            $meta      = $compiled['meta'];
            $replyText = $compiled['body'];
            $mediaPath = $compiled['media_path'];

            if (in_array($msgType, ['location', 'poll'], true)) {
                TemplatePayloadBuilder::validateSemantics($request, $msgType);
            }
        }

        return [
            'wa_device_id' => $request->wa_device_id ?: null,
            'keyword'      => $primaryKeyword,
            'keywords'     => $keywords,
            'match_type'   => $request->match_type,
            'message_type' => $msgType,
            'template_id'  => $templateId,
            'reply_text'   => $replyText,
            'media_path'   => $mediaPath,
            'meta'         => $meta,
        ];
    }
}
