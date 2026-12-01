<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Csv;

/** VAL-06 for every CSV export: a cell a spreadsheet would read as a formula gets a leading apostrophe. */
final class CsvCell
{
    public static function guard(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
