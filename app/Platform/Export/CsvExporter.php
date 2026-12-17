<?php

declare(strict_types=1);

namespace App\Platform\Export;

use RuntimeException;

/**
 * Native PHP CSV serializer with spreadsheet formula-injection protection (PRD §9.3).
 */
final class CsvExporter
{
    /**
     * Neutralizes leading characters that spreadsheet engines evaluate as formulas.
     */
    public static function sanitizeCell(string|int|float|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        $text = str_replace("\0", '', (string) $value);
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $text;
        }
        return $text;
    }

    /**
     * @param list<string> $headers
     * @param iterable<int, list<string|int|float|bool|null>> $rows
     */
    public static function encode(array $headers, iterable $rows, bool $utf8Bom = true): string
    {
        $handle = fopen('php://temp', 'r+b');
        if ($handle === false) {
            throw new RuntimeException('Unable to allocate temporary CSV buffer.');
        }

        if ($utf8Bom) {
            fwrite($handle, "\xEF\xBB\xBF");
        }

        fputcsv($handle, array_map(self::sanitizeCell(...), $headers), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, array_map(self::sanitizeCell(...), $row), ',', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        if (!is_string($csv)) {
            throw new RuntimeException('Unable to read generated CSV buffer.');
        }
        return $csv;
    }
}
