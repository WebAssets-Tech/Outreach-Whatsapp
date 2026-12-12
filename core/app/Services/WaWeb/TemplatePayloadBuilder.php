<?php

namespace App\Services\WaWeb;

use App\Models\WaWeb\WaWebTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TemplatePayloadBuilder
{
    public const SUPPORTED_TYPES = ['text', 'image', 'video', 'audio', 'document', 'location', 'poll'];

    public static function validationRules(string $type, bool $requireMedia = true): array
    {
        $rules = match ($type) {
            'text' => [
                'body'      => 'nullable|string',
                'meta.body' => 'nullable|string',
            ],
            'image' => [
                'media'        => ($requireMedia ? 'required' : 'nullable') . '|file|mimes:jpeg,jpg,png,webp,gif|max:16384',
                'body'         => 'nullable|string|max:4096',
                'meta.caption' => 'nullable|string|max:4096',
            ],
            'video' => [
                'media'            => ($requireMedia ? 'required' : 'nullable') . '|file|mimes:mp4,mov,avi,webm,mkv|max:25600',
                'body'             => 'nullable|string|max:4096',
                'meta.caption'     => 'nullable|string|max:4096',
                'meta.gifPlayback' => 'nullable|boolean',
            ],
            'audio' => [
                'media'    => ($requireMedia ? 'required' : 'nullable') . '|file|mimes:mp3,wav,ogg,m4a,aac,webm|max:16384',
                'meta.ptt' => 'nullable|boolean',
            ],
            'document' => [
                'media'              => ($requireMedia ? 'required' : 'nullable') . '|file|max:25600',
                'body'               => 'nullable|string|max:4096',
                'meta.caption'       => 'nullable|string|max:4096',
                'meta.document_name' => 'nullable|string|max:200',
            ],
            'location' => [
                'meta.latitude'  => 'required|numeric|between:-90,90',
                'meta.longitude' => 'required|numeric|between:-180,180',
            ],
            'poll' => [
                'meta.poll_name'        => 'required|string|max:255',
                'meta.poll_values'      => 'required|array|min:2|max:12',
                'meta.poll_values.*'    => 'nullable|string|max:120',
                'meta.selectable_count' => 'required|integer|min:1|max:12',
            ],
            default => [],
        };

        return $rules;
    }

    /**
     * Validate extra semantic rules across template types (e.g. non-empty text body, distinct poll options).
     */
    public static function validateSemantics(Request $request, string $type, string $prefix = 'meta'): void
    {
        if ($type === 'text') {
            $text = trim((string) ($request->input("{$prefix}.body") ?? $request->input('body', '')));
            if ($text === '') {
                throw ValidationException::withMessages([
                    "{$prefix}.body" => ['Please enter message text for a text template.'],
                ]);
            }
        }

        if ($type === 'poll') {
            $rawOptions = (array) $request->input("{$prefix}.poll_values", []);
            $options    = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $rawOptions), fn ($v) => $v !== '')));
            if (count($options) < 2) {
                throw ValidationException::withMessages([
                    "{$prefix}.poll_values" => ['A poll requires at least 2 distinct non-empty options.'],
                ]);
            }
            $selectable = (int) $request->input("{$prefix}.selectable_count", 1);
            if ($selectable > count($options)) {
                throw ValidationException::withMessages([
                    "{$prefix}.selectable_count" => ['Selectable option count cannot exceed the number of poll options.'],
                ]);
            }
        }
    }

    /**
     * Build structured meta, summary body, and media_path from an HTTP request.
     */
    public static function buildFromRequest(
        Request $request,
        string $type,
        string $subDir = 'templates',
        ?int $userId = null,
        ?array $existingMeta = null,
        string $fileInput = 'media',
        string $prefix = 'meta'
    ): array {
        $existingMeta = $existingMeta ?? [];
        $inputMeta    = (array) $request->input($prefix, []);

        $mediaPath    = $existingMeta['media_path'] ?? null;
        $documentName = $existingMeta['document_name'] ?? null;
        $mimeType     = $existingMeta['mime_type'] ?? null;

        if (in_array($type, ['image', 'video', 'audio', 'document'], true) && $request->hasFile($fileInput)) {
            $stored = MediaStorage::store($request->file($fileInput), $subDir, $userId);
            if ($mediaPath && $mediaPath !== $stored['path']) {
                MediaStorage::delete($mediaPath);
            }
            $mediaPath    = $stored['path'];
            $mimeType     = $stored['mime_type'];
            $documentName = trim((string) ($inputMeta['document_name'] ?? '')) ?: $stored['original_name'];
        } elseif ($type === 'document' && !empty($inputMeta['document_name'])) {
            $documentName = trim((string) $inputMeta['document_name']);
        } elseif (!in_array($type, ['image', 'video', 'audio', 'document'], true)) {
            if ($mediaPath) {
                MediaStorage::delete($mediaPath);
            }
            $mediaPath    = null;
            $documentName = null;
            $mimeType     = null;
        }

        $textFallback = $request->input('body') ?? $request->input('message') ?? '';
        $bodyText     = trim((string) ($inputMeta['body'] ?? $inputMeta['caption'] ?? $textFallback));

        $meta = match ($type) {
            'text' => [
                'body' => (string) ($inputMeta['body'] ?? $textFallback),
            ],
            'image' => [
                'caption'    => (string) ($inputMeta['caption'] ?? $textFallback),
                'media_path' => $mediaPath,
                'mime_type'  => $mimeType,
            ],
            'video' => [
                'caption'     => (string) ($inputMeta['caption'] ?? $textFallback),
                'media_path'  => $mediaPath,
                'mime_type'   => $mimeType,
                'gifPlayback' => (bool) ($inputMeta['gifPlayback'] ?? false),
            ],
            'audio' => [
                'media_path' => $mediaPath,
                'mime_type'  => $mimeType,
                'ptt'        => (bool) ($inputMeta['ptt'] ?? false),
            ],
            'document' => [
                'caption'       => (string) ($inputMeta['caption'] ?? $textFallback),
                'media_path'    => $mediaPath,
                'document_name' => $documentName ?: 'document',
                'mime_type'     => $mimeType,
            ],
            'location' => [
                'latitude'  => (float) ($inputMeta['latitude'] ?? 0),
                'longitude' => (float) ($inputMeta['longitude'] ?? 0),
            ],
            'poll' => [
                'poll_name'        => trim((string) ($inputMeta['poll_name'] ?? '')),
                'poll_values'      => array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($inputMeta['poll_values'] ?? [])), fn ($v) => $v !== ''))),
                'selectable_count' => max(1, (int) ($inputMeta['selectable_count'] ?? 1)),
            ],
            default => [
                'body' => $bodyText,
            ],
        };

        $summaryBody = match ($type) {
            'location' => sprintf('Location: %s, %s', $meta['latitude'], $meta['longitude']),
            'poll'     => $meta['poll_name'],
            'audio'    => ($meta['ptt'] ? 'Voice Note' : 'Audio') . ($mediaPath ? ': ' . basename($mediaPath) : ''),
            default    => (string) ($meta['body'] ?? $meta['caption'] ?? $bodyText),
        };

        $variables = self::extractVariables($summaryBody . ' ' . json_encode($meta));

        return [
            'type'       => $type,
            'meta'       => $meta,
            'body'       => $summaryBody,
            'media_path' => $mediaPath,
            'variables'  => $variables,
        ];
    }

    public static function extractVariables(string $content): array
    {
        preg_match_all('/\{\{?\s*([a-zA-Z0-9_]+)\s*\}?\}/', $content, $matches);
        return array_values(array_unique($matches[1] ?? []));
    }

    public static function replaceShortcodes(?string $text, array $vars = []): string
    {
        $text = (string) $text;
        if ($text === '' || $vars === []) {
            return $text;
        }

        $search  = [];
        $replace = [];
        foreach ($vars as $key => $value) {
            $keyStr    = trim((string) $key);
            $valStr    = (string) $value;
            $search[]  = '{{' . $keyStr . '}}';
            $replace[] = $valStr;
            $search[]  = '{' . $keyStr . '}';
            $replace[] = $valStr;
        }

        return str_replace($search, $replace, $text);
    }

    /**
     * Build a ready-to-send Baileys payload from a type + meta array + contact variables.
     */
    public static function buildBaileysPayload(string $type, array $meta, array $vars = []): array
    {
        $bodyText = $meta['body'] ?? $meta['caption'] ?? '';
        $bodyText = self::replaceShortcodes($bodyText, $vars);

        $mediaTarget = MediaStorage::resolveTarget($meta['media_path'] ?? null);
        $fileName    = $meta['document_name'] ?? (!empty($meta['media_path']) ? basename($meta['media_path']) : null);
        $mimeType    = $meta['mime_type'] ?? null;
        $isVoiceNote = (bool) ($meta['ptt'] ?? false);

        if ($type === 'poll') {
            $meta['poll_name']   = self::replaceShortcodes((string) ($meta['poll_name'] ?? $bodyText), $vars);
            $meta['poll_values'] = array_map(
                fn ($opt) => self::replaceShortcodes((string) $opt, $vars),
                (array) ($meta['poll_values'] ?? [])
            );
        }

        return BaileysClient::formatMessagePayload(
            $type,
            $bodyText,
            $mediaTarget,
            $fileName,
            $mimeType,
            $isVoiceNote,
            $meta
        );
    }

    public static function fromTemplate(WaWebTemplate $template, array $vars = []): array
    {
        return self::buildBaileysPayload($template->type, $template->resolvedMeta(), $vars);
    }
}
