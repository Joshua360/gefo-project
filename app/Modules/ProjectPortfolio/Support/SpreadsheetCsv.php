<?php

namespace App\Modules\ProjectPortfolio\Support;

/** CSV that is safe to open in Excel, LibreOffice or Google Sheets. */
final class SpreadsheetCsv
{
    /**
     * Text from GEF's feed or from staff: a leading =, +, -, @, tab or
     * carriage return would run as a formula, so an apostrophe keeps it text.
     */
    public static function cell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /**
     * One record as RFC 4180 describes it, every cell made safe, ending in
     * CRLF. A cell with a comma, a quote or a line break is quoted.
     *
     * @param  list<string|null>  $cells
     */
    public static function line(array $cells): string
    {
        $cells = array_map(static function (?string $value): string {
            $value = self::cell($value);

            return preg_match('/[",\r\n]/', $value) === 1 ? '"'.str_replace('"', '""', $value).'"' : $value;
        }, $cells);

        return implode(',', $cells)."\r\n";
    }
}
