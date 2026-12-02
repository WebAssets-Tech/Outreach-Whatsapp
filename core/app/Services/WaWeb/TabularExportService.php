<?php

namespace App\Services\WaWeb;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generates CSV and XLSX file downloads for WaWeb groups and number check reports.
 */
class TabularExportService
{
    /**
     * Download tabular rows as CSV (with UTF-8 BOM) or Excel (.xlsx).
     *
     * @param array<int, string>            $headers
     * @param array<int, array<int, mixed>> $rows
     */
    public static function download(string $baseFilename, array $headers, array $rows, string $format = 'csv'): Response|BinaryFileResponse
    {
        $safeName = preg_replace('/[^A-Za-z0-9_\-]+/', '-', trim($baseFilename)) ?: 'export';
        $format   = strtolower($format) === 'xlsx' ? 'xlsx' : 'csv';

        if ($format === 'xlsx') {
            return self::downloadXlsx("{$safeName}.xlsx", $headers, $rows);
        }

        return self::downloadCsv("{$safeName}.csv", $headers, $rows);
    }

    private static function downloadCsv(string $filename, array $headers, array $rows): Response
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn ($v) => (string) ($v ?? ''), $row));
        }
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return response($content, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private static function downloadXlsx(string $filename, array $headers, array $rows): BinaryFileResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();

        foreach ($headers as $colIdx => $header) {
            $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1) . '1';
            $sheet->setCellValue($cellCoord, (string) $header);
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);

        foreach ($rows as $rowIdx => $row) {
            $excelRow = $rowIdx + 2;
            foreach (array_values($row) as $colIdx => $value) {
                $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1) . $excelRow;
                // Write strings explicitly so long phone numbers are never coerced to scientific notation.
                $sheet->setCellValueExplicit($cellCoord, (string) ($value ?? ''), DataType::TYPE_STRING);
            }
        }

        foreach (range(1, max(1, count($headers))) as $colIdx) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'wa_exp_') . '.xlsx';
        $writer   = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
