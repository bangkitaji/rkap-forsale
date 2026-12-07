<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\IOFactory;

class RkapUploadHelper
{
    public const MONTH_NAMES = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
        4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September',
        10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public const MONTH_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public static function monthName(int $month): string
    {
        return self::MONTH_NAMES[$month] ?? '';
    }

    /**
     * Parse an uploaded Excel or CSV file into [headers, dataRows].
     *
     * @return array{0: list<string>, 1: list<list<string>>}|array{}
     */
    public static function parseTabularFile(string $filePath, string $extension, array &$errors): array
    {
        $ext = strtolower($extension);

        if (in_array($ext, ['xlsx', 'xls'], true)) {
            try {
                $reader = IOFactory::createReaderForFile($filePath);
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($filePath);
                $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

                if (empty($rows)) {
                    return [];
                }

                $headers = array_map(static fn ($h) => trim((string) ($h ?? '')), array_shift($rows));
                $dataRows = [];

                foreach ($rows as $row) {
                    $stringRow = array_map(static fn ($v) => (string) ($v ?? ''), $row);
                    if (count(array_filter($stringRow, static fn ($v) => trim($v) !== '')) === 0) {
                        continue;
                    }
                    $dataRows[] = $stringRow;
                }

                return [$headers, $dataRows];
            } catch (\Throwable $e) {
                $errors[] = 'Gagal membaca file Excel: ' . $e->getMessage();

                return [];
            }
        }

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return [];
        }

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);

            return [];
        }

        $headers = array_map(static fn ($h) => trim((string) $h), $headers);
        $dataRows = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, static fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $dataRows[] = $row;
        }

        fclose($handle);

        return [$headers, $dataRows];
    }

    /**
     * Normalize tabular rows against header names, skipping Excel hint rows like `(auto)`.
     *
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @return list<array<string, mixed>>
     */
    public static function normalizeBudgetItemRows(array $headers, array $rows): array
    {
        $normalized = [];

        foreach ($rows as $index => $row) {
            $assoc = [];
            foreach ($headers as $i => $header) {
                $assoc[$header] = isset($row[$i]) ? trim((string) $row[$i]) : null;
            }
            if (isset($assoc['budget_item_id']) && str_starts_with((string) $assoc['budget_item_id'], '(')) {
                continue;
            }
            $assoc['_row_number'] = $index + 2;
            $normalized[] = $assoc;
        }

        return $normalized;
    }

    public static function sanitizeAmount(string $raw): float
    {
        $s = trim($raw);

        if ($s === '' || $s === '-') {
            return 0.0;
        }

        $dotCount = substr_count($s, '.');
        $commaCount = substr_count($s, ',');

        if ($dotCount > 0 && $commaCount > 0) {
            $lastDot = strrpos($s, '.');
            $lastComma = strrpos($s, ',');

            if ($lastDot > $lastComma) {
                $s = str_replace(',', '', $s);
            } else {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            }
        } elseif ($dotCount > 1) {
            $s = str_replace('.', '', $s);
        } elseif ($commaCount > 1) {
            $s = str_replace(',', '', $s);
        } elseif ($commaCount === 1 && $dotCount === 0) {
            $s = str_replace(',', '.', $s);
        }

        return (float) $s;
    }
}
