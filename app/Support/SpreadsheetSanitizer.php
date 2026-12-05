<?php

namespace App\Support;

/**
 * Neutralizes spreadsheet formula / CSV injection payloads on exported text cells
 * while preserving numeric values (int/float and unsigned decimal strings).
 */
final class SpreadsheetSanitizer
{
    /**
     * Characters interpreted by Excel, LibreOffice Calc, and Google Sheets as
     * formula or DDE execution triggers at the start of a cell.
     */
    private const LEADING_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Formula trigger characters when preceded by leading whitespace/control chars.
     */
    private const TRIMMED_TRIGGERS = ['=', '+', '-', '@'];

    public static function sanitizeCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $firstChar = $value[0];
        $trimmed = ltrim($value, " \t\r\n");

        if (
            in_array($firstChar, self::LEADING_TRIGGERS, true)
            || ($trimmed !== '' && in_array($trimmed[0], self::TRIMMED_TRIGGERS, true))
        ) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Sanitize every cell in an exported spreadsheet row.
     *
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(static fn (mixed $cell): mixed => self::sanitizeCell($cell), $row);
    }
}
