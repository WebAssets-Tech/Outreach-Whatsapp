<?php

namespace App\Services\WaWeb;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Parses phone/name entries from raw text input or uploaded CSV/TXT/Excel sheets.
 */
class ContactFileParser
{
    /**
     * Parse raw delimiter-separated lines (phone or "name, phone") into normalized entries.
     *
     * @return array<int, array{phone: string, name: string}>
     */
    public static function parseText(?string $raw): array
    {
        if (!$raw || trim($raw) === '') {
            return [];
        }

        $entries = [];
        foreach (preg_split('/[\r\n;]+/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (str_contains($line, ',')) {
                $parts = str_getcsv($line);
                $entry = self::extractEntryFromCells($parts);
                if ($entry) {
                    $entries[] = $entry;
                    continue;
                }
                // Comma-separated numbers on a single line (e.g. "923001111111, 923002222222")
                foreach ($parts as $cell) {
                    $phone = self::sanitizePhone($cell);
                    if ($phone) {
                        $entries[] = ['phone' => $phone, 'name' => $phone];
                    }
                }
                continue;
            }

            $phone = self::sanitizePhone($line);
            if ($phone) {
                $entries[] = ['phone' => $phone, 'name' => $phone];
            }
        }

        return self::deduplicate($entries);
    }

    /**
     * Parse an uploaded CSV, TXT, XLS, or XLSX contact sheet into normalized entries.
     *
     * @return array<int, array{phone: string, name: string}>
     */
    public static function parseFile(UploadedFile $file): array
    {
        $ext  = strtolower($file->getClientOriginalExtension());
        $rows = [];

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $rows        = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } elseif (($handle = fopen($file->getRealPath(), 'rb')) !== false) {
            while (($cols = fgetcsv($handle)) !== false) {
                $rows[] = $cols;
            }
            fclose($handle);
        }

        if (empty($rows)) {
            return [];
        }

        if (isset($rows[0][0])) {
            $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rows[0][0]);
        }

        $nameIdx  = null;
        $phoneIdx = null;
        $startRow = 0;

        $firstRow = array_map(fn ($v) => strtolower(trim((string) $v)), $rows[0]);
        foreach ($firstRow as $idx => $hdr) {
            if (in_array($hdr, ['name', 'full_name', 'fullname', 'customer', 'customer_name', 'contact_name'], true)) {
                $nameIdx = $idx;
            } elseif (in_array($hdr, ['phone', 'mobile', 'number', 'whatsapp', 'phone_number', 'mobile_number', 'contact'], true)) {
                $phoneIdx = $idx;
            }
        }

        if ($nameIdx !== null || $phoneIdx !== null) {
            $startRow = 1;
        }

        $entries = [];
        foreach (array_slice($rows, $startRow) as $cols) {
            if (!is_array($cols) || count(array_filter($cols, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            if ($phoneIdx !== null) {
                $phone = self::sanitizePhone((string) ($cols[$phoneIdx] ?? ''));
                if (!$phone) {
                    continue;
                }
                $rawName   = $nameIdx !== null ? trim((string) ($cols[$nameIdx] ?? '')) : '';
                $entries[] = ['phone' => $phone, 'name' => $rawName !== '' ? $rawName : $phone];
                continue;
            }

            $entry = self::extractEntryFromCells($cols);
            if ($entry) {
                $entries[] = $entry;
            }
        }

        return self::deduplicate($entries);
    }

    /**
     * @param  array<int, array{phone: string, name: string}> $entries
     * @return array<int, array{phone: string, name: string}>
     */
    public static function deduplicate(array $entries): array
    {
        $unique = [];
        foreach ($entries as $entry) {
            $phone = $entry['phone'];
            if (!isset($unique[$phone])) {
                $unique[$phone] = $entry;
            } elseif ($unique[$phone]['name'] === $phone && $entry['name'] !== $phone) {
                $unique[$phone]['name'] = $entry['name'];
            }
        }

        return array_values($unique);
    }

    public static function sanitizePhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if (strlen($digits) < 6 || strlen($digits) > 16) {
            return null;
        }

        return $digits;
    }

    /**
     * @return array{phone: string, name: string}|null
     */
    private static function extractEntryFromCells(array $cols): ?array
    {
        $c0 = trim((string) ($cols[0] ?? ''));
        $c1 = trim((string) ($cols[1] ?? ''));
        $p0 = self::sanitizePhone($c0);
        $p1 = self::sanitizePhone($c1);

        if ($p1 && (!$p0 || !preg_match('/^\+?\d[\d\s\-]{5,}$/', $c0))) {
            return ['phone' => $p1, 'name' => $c0 !== '' ? $c0 : $p1];
        }

        if ($p0 && !$p1) {
            return ['phone' => $p0, 'name' => $c1 !== '' ? $c1 : $p0];
        }

        return null;
    }
}
