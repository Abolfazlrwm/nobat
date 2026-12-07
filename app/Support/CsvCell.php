<?php

namespace App\Support;

/**
 * Neutralises spreadsheet formula injection (CWE-1236) in CSV exports.
 *
 * Customer names and notes come from anonymous visitors. A value such as
 * =HYPERLINK("https://evil.example","Open") becomes a live formula when the
 * manager opens the export in Excel or LibreOffice. Prefixing a quote makes
 * spreadsheet applications render the value as text; the visible content is
 * otherwise unchanged. XLSX exports are unaffected: they write inline strings.
 */
final class CsvCell
{
    private const FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r", "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}"];

    public static function safe(mixed $value): string|int|float|null
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $first = mb_substr(ltrim($value, " \n"), 0, 1);

        return in_array($first, self::FORMULA_TRIGGERS, true) ? "'".$value : $value;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<int, mixed>
     */
    public static function row(array $row): array
    {
        return array_map(self::safe(...), $row);
    }
}
