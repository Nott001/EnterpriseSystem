<?php

declare(strict_types=1);

namespace Modules\Sales\Domain;

/** Continuous per-terminal receipt numbers, never reset (spec 09 §4): `{terminal_code}-{seq:8}`. */
final class ReceiptNumber
{
    public static function format(string $terminalCode, int $sequence): string
    {
        return $terminalCode.'-'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
    }
}
