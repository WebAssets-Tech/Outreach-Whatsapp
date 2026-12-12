<?php

namespace App\Services\WaWeb;

use Illuminate\Http\UploadedFile;

class MediaStorage
{
    public const BASE_DIR = 'assets/uploads/wa_web';

    /**
     * Store an uploaded WhatsApp Web media file directly under public assets/uploads/wa_web/
     * so both local Node/Baileys and external servers can access it without symlink issues.
     */
    public static function store(UploadedFile $file, string $subDir = 'general', ?int $userId = null): array
    {
        $subDir = trim(preg_replace('/[^a-zA-Z0-9_\-\/]/', '', $subDir), '/');
        $relDir = self::BASE_DIR . ($subDir !== '' ? '/' . $subDir : '') . ($userId ? '/' . $userId : '');
        $absDir = public_path($relDir);

        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }

        $originalName = $file->getClientOriginalName() ?: 'file';
        $mimeType     = $file->getMimeType() ?: 'application/octet-stream';
        $safeBase     = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $originalName);
        $cleanName    = time() . '_' . substr(md5(uniqid('', true)), 0, 8) . '_' . $safeBase;

        $file->move($absDir, $cleanName);

        $relativePath = "{$relDir}/{$cleanName}";

        return [
            'path'          => $relativePath,
            'abs_path'      => $absDir . DIRECTORY_SEPARATOR . $cleanName,
            'url'           => url($relativePath),
            'original_name' => $originalName,
            'mime_type'     => $mimeType,
            'detected_type' => self::detectTypeFromMime($mimeType),
        ];
    }

    public static function detectTypeFromMime(?string $mime): string
    {
        $mime = strtolower((string) $mime);
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if (str_starts_with($mime, 'video/')) {
            return 'video';
        }
        if (str_starts_with($mime, 'audio/')) {
            return 'audio';
        }

        return 'document';
    }

    /**
     * Convert a stored relative path into a browser-viewable HTTP URL.
     */
    public static function toUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return url(ltrim(str_replace('\\', '/', $path), '/'));
    }

    /**
     * Resolve the best target for Baileys sendMessage: local filesystem path if Node runs on localhost,
     * otherwise a publicly reachable HTTP URL.
     */
    public static function resolveTarget(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $clean         = ltrim(str_replace('\\', '/', $path), '/');
        $serverHost    = strtolower((string) parse_url((string) config('wa_web.server_url'), PHP_URL_HOST));
        $isLocalServer = in_array($serverHost, ['127.0.0.1', 'localhost', '::1', ''], true);

        if ($isLocalServer) {
            $abs = public_path($clean);
            if (is_file($abs)) {
                return $abs;
            }
            if (str_starts_with($clean, 'storage/')) {
                $legacy = storage_path('app/public/' . substr($clean, strlen('storage/')));
                if (is_file($legacy)) {
                    return $legacy;
                }
            }
        }

        return url($clean);
    }

    /**
     * Safely delete an uploaded file scoped strictly inside assets/uploads/wa_web/.
     */
    public static function delete(?string $path): void
    {
        if (!$path || preg_match('#^https?://#i', $path)) {
            return;
        }

        $clean = ltrim(str_replace('\\', '/', $path), '/');
        if (!str_starts_with($clean, self::BASE_DIR . '/')) {
            return;
        }

        $baseReal = realpath(public_path(self::BASE_DIR));
        $fileReal = realpath(public_path($clean));
        if ($baseReal && $fileReal && str_starts_with($fileReal, $baseReal) && is_file($fileReal)) {
            @unlink($fileReal);
        }
    }
}
