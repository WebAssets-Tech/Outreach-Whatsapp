<?php

namespace App\Http\Controllers\User\WaWeb;

use App\Http\Controllers\Controller;
use App\Models\WaWeb\WaDevice;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebCustomer;
use App\Models\WaWeb\WaWebMessage;
use App\Models\WaWeb\WaWebTemplate;
use App\Services\WaWeb\BaileysClient;
use App\Services\WaWeb\MediaStorage;
use App\Services\WaWeb\TemplatePayloadBuilder;
use Illuminate\Http\Request;

class SendMessageController extends Controller
{
    public function create(Request $request)
    {
        $pageTitle = 'Instant Single Message';
        $user      = getParentUser();
        $devices   = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->get();
        $customers = WaWebCustomer::where('user_id', $user->id)->latest()->get();
        $templates = WaWebTemplate::where('user_id', $user->id)->where('status', 'active')->latest()->get();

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

        $preselectedTemplateId = $request->integer('template_id') ?: null;

        return view('Template::user.wa_web.messages.send', compact(
            'pageTitle',
            'devices',
            'customers',
            'templates',
            'templatesJson',
            'preselectedTemplateId'
        ));
    }

    public function store(Request $request)
    {
        $user     = getParentUser();
        $useTpl   = $request->boolean('use_template_direct') && $request->filled('template_id');
        $type     = (string) $request->input('type', 'text');

        // Backward-compatible detection when simple caller submits 'media' without explicit 'type'
        if (!$request->filled('type') && $request->hasFile('media')) {
            $type = MediaStorage::detectTypeFromMime($request->file('media')->getMimeType());
        }

        $rules = [
            'wa_device_id'     => 'required|integer',
            'phone'            => 'required|string|max:40',
            'recipient_name'   => 'nullable|string|max:150',
            'type'             => 'nullable|in:' . implode(',', TemplatePayloadBuilder::SUPPORTED_TYPES),
            'template_id'      => 'nullable|integer',
            'message'          => 'nullable|string',
            'save_as_template' => 'nullable|boolean',
            'template_title'   => 'nullable|string|max:120',
        ];

        $loadedTemplate = null;
        if ($useTpl) {
            $loadedTemplate = WaWebTemplate::where('user_id', $user->id)->findOrFail($request->template_id);
        } elseif ($request->filled('type') || $request->hasFile('media') || $request->filled('meta.body') || $request->filled('message')) {
            $rules = array_merge($rules, TemplatePayloadBuilder::validationRules($type, false));
        }

        $request->validate($rules);

        if (!$loadedTemplate && $type === 'text' && !$request->filled('meta.body') && !$request->filled('message') && !$request->hasFile('media')) {
            $notify[] = ['error', 'Please enter a message or attach a media file.'];
            return back()->withNotify($notify);
        }

        if (!$loadedTemplate && in_array($type, ['location', 'poll'], true)) {
            TemplatePayloadBuilder::validateSemantics($request, $type);
        }

        $device = WaDevice::where('user_id', $user->id)->where('status', 'authenticated')->findOrFail($request->wa_device_id);
        $phone  = preg_replace('/\D+/', '', (string) $request->phone);
        if (strlen($phone) < 7) {
            $notify[] = ['error', 'Enter a valid WhatsApp number with country code.'];
            return back()->withNotify($notify);
        }

        $contactName = trim((string) $request->input('recipient_name', '')) ?: $phone;
        $vars        = ['name' => $contactName, 'phone' => $phone];

        $mediaPath = null;
        $bodyLog   = null;

        if ($loadedTemplate) {
            $type      = $loadedTemplate->type;
            $meta      = $loadedTemplate->resolvedMeta();
            $mediaPath = $meta['media_path'] ?? $loadedTemplate->media_path;
            $bodyLog   = TemplatePayloadBuilder::replaceShortcodes($meta['body'] ?? $meta['caption'] ?? $loadedTemplate->body ?? '', $vars);
            $payload   = TemplatePayloadBuilder::fromTemplate($loadedTemplate, $vars);
        } else {
            // Preserve existing template's media if user loaded a template into the rich composer without uploading a new file
            $existingMeta = [];
            if ($request->filled('template_id')) {
                $srcTpl = WaWebTemplate::where('user_id', $user->id)->find($request->template_id);
                if ($srcTpl && $srcTpl->type === $type) {
                    $existingMeta = $srcTpl->resolvedMeta();
                }
            }

            $compiled  = TemplatePayloadBuilder::buildFromRequest($request, $type, 'outbound', $user->id, $existingMeta);
            $meta      = $compiled['meta'];
            $mediaPath = $compiled['media_path'];
            $bodyLog   = TemplatePayloadBuilder::replaceShortcodes($compiled['body'], $vars);
            $payload   = TemplatePayloadBuilder::buildBaileysPayload($type, $meta, $vars);

            if ($request->boolean('save_as_template')) {
                WaWebTemplate::create([
                    'user_id'    => $user->id,
                    'title'      => trim((string) $request->input('template_title')) ?: ('Quick Template ' . now()->format('M d H:i')),
                    'type'       => $compiled['type'],
                    'body'       => $compiled['body'],
                    'media_path' => $compiled['media_path'],
                    'meta'       => $compiled['meta'],
                    'variables'  => $compiled['variables'],
                    'status'     => 'active',
                ]);
            }
        }

        try {
            $sent = (new BaileysClient())->sendMessage($device->session_id, $phone, $payload);

            $chat = WaWebChat::firstOrCreate(
                ['wa_device_id' => $device->id, 'jid' => $phone . '@s.whatsapp.net'],
                ['user_id' => $user->id, 'phone_number' => $phone, 'name' => '+' . $phone]
            );

            WaWebMessage::create([
                'wa_device_id'        => $device->id,
                'wa_web_chat_id'      => $chat->id,
                'whatsapp_message_id' => $sent['message']['key']['id'] ?? null,
                'direction'           => 'out',
                'type'                => $type,
                'body'                => $bodyLog,
                'media_path'          => $mediaPath,
                'status'              => 'sent',
                'sent_at'             => now(),
            ]);
            $chat->update(['last_message_at' => now()]);

            $notify[] = ['success', 'Message sent immediately via WhatsApp Web.' . ($request->boolean('save_as_template') ? ' Template saved cleanly.' : '')];
        } catch (\Throwable $e) {
            $notify[] = ['error', $e->getMessage()];
        }

        return back()->withNotify($notify);
    }
}
