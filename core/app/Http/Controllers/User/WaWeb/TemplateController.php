<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index(Request $request)
    {
        $pageTitle = 'WhatsApp Web Local Templates';
        $user      = getParentUser();

        $baseQuery = WaWebTemplate::where('user_id', $user->id);
        $stats     = [
            'total'    => (clone $baseQuery)->count(),
            'active'   => (clone $baseQuery)->where('status', 'active')->count(),
            'inactive' => (clone $baseQuery)->where('status', 'inactive')->count(),
        ];

        $search = trim((string) $request->search);
        $type   = trim((string) $request->type);
        $status = trim((string) $request->status);

        $templates = (clone $baseQuery)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('body', 'like', "%{$search}%");
                });
            })
            ->when($type !== '' && in_array($type, TemplatePayloadBuilder::SUPPORTED_TYPES, true), fn ($q) => $q->where('type', $type))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(getPaginate())
            ->withQueryString();

        return view('Template::user.wa_web.templates.index', compact('pageTitle', 'templates', 'stats', 'search', 'type', 'status'));
    }

    public function create()
    {
        $pageTitle = 'Create Local Template';
        $template  = new WaWebTemplate(['type' => 'text', 'status' => 'active']);
        $meta      = $template->resolvedMeta();

        return view('Template::user.wa_web.templates.create', compact('pageTitle', 'template', 'meta'));
    }

    public function store(Request $request)
    {
        if ($request->filled('id')) {
            return $this->update($request, $request->id);
        }

        $type  = (string) $request->input('type', 'text');
        $rules = array_merge([
            'title'  => 'required|string|max:120',
            'type'   => 'required|in:' . implode(',', TemplatePayloadBuilder::SUPPORTED_TYPES),
            'status' => 'nullable|in:active,inactive',
        ], TemplatePayloadBuilder::validationRules($type, true));

        $request->validate($rules);
        TemplatePayloadBuilder::validateSemantics($request, $type);

        $user     = getParentUser();
        $compiled = TemplatePayloadBuilder::buildFromRequest($request, $type, 'templates', $user->id);

        $template = WaWebTemplate::create([
            'user_id'    => $user->id,
            'title'      => trim((string) $request->title),
            'type'       => $compiled['type'],
            'body'       => $compiled['body'],
            'media_path' => $compiled['media_path'],
            'meta'       => $compiled['meta'],
            'variables'  => $compiled['variables'],
            'status'     => $request->input('status', 'active'),
        ]);

        $notify[] = ['success', 'Template created successfully.'];
        return to_route('user.wa_web.templates.show', $template->id)->withNotify($notify);
    }

    public function show(Request $request, $id)
    {
        $user     = getParentUser();
        $template = WaWebTemplate::where('user_id', $user->id)->findOrFail($id);
        $meta     = $template->resolvedMeta();

        if ($request->expectsJson() || $request->boolean('json')) {
            return response()->json([
                'success'  => true,
                'template' => [
                    'id'         => $template->id,
                    'title'      => $template->title,
                    'type'       => $template->type,
                    'status'     => $template->status ?: 'active',
                    'body'       => $template->body,
                    'media_path' => $template->media_path,
                    'media_url'  => $meta['media_url'] ?? null,
                    'meta'       => $meta,
                    'variables'  => $template->variables ?? [],
                ],
            ]);
        }

        $pageTitle = 'Template Preview - ' . $template->title;
        return view('Template::user.wa_web.templates.show', compact('pageTitle', 'template', 'meta'));
    }

    public function edit($id)
    {
        $user      = getParentUser();
        $template  = WaWebTemplate::where('user_id', $user->id)->findOrFail($id);
        $meta      = $template->resolvedMeta();
        $pageTitle = 'Edit Template - ' . $template->title;

        return view('Template::user.wa_web.templates.edit', compact('pageTitle', 'template', 'meta'));
    }

    public function update(Request $request, $id)
    {
        $user         = getParentUser();
        $template     = WaWebTemplate::where('user_id', $user->id)->findOrFail($id);
        $existingMeta = $template->resolvedMeta();
        $type         = (string) $request->input('type', $template->type);

        $hasExistingMedia = $template->type === $type && !empty($existingMeta['media_path']);
        $rules            = array_merge([
            'title'  => 'required|string|max:120',
            'type'   => 'required|in:' . implode(',', TemplatePayloadBuilder::SUPPORTED_TYPES),
            'status' => 'nullable|in:active,inactive',
        ], TemplatePayloadBuilder::validationRules($type, !$hasExistingMedia));

        $request->validate($rules);
        TemplatePayloadBuilder::validateSemantics($request, $type);

        $compiled = TemplatePayloadBuilder::buildFromRequest($request, $type, 'templates', $user->id, $existingMeta);

        $template->update([
            'title'      => trim((string) $request->title),
            'type'       => $compiled['type'],
            'body'       => $compiled['body'],
            'media_path' => $compiled['media_path'],
            'meta'       => $compiled['meta'],
            'variables'  => $compiled['variables'],
            'status'     => $request->input('status', $template->status ?: 'active'),
        ]);

        $notify[] = ['success', 'Template updated successfully.'];
        return to_route('user.wa_web.templates.show', $template->id)->withNotify($notify);
    }

    public function toggleStatus(Request $request, $id)
    {
        $user     = getParentUser();
        $template = WaWebTemplate::where('user_id', $user->id)->findOrFail($id);
        $next     = ($template->status ?: 'active') === 'active' ? 'inactive' : 'active';
        $template->update(['status' => $next]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'status' => $next]);
        }

        $notify[] = ['success', 'Template status updated to ' . $next . '.'];
        return back()->withNotify($notify);
    }

    public function destroy($id)
    {
        $user     = getParentUser();
        $template = WaWebTemplate::where('user_id', $user->id)->findOrFail($id);
        MediaStorage::delete($template->media_path);
        MediaStorage::delete($template->meta['media_path'] ?? null);
        $template->delete();

        $notify[] = ['success', 'Template deleted successfully.'];
        return back()->withNotify($notify);
    }
}
