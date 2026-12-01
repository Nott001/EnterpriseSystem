<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/**
 * WCAG 2.x contrast of a #RRGGBB colour against white text (ADR 029 item 8). Text on theme and tile colours is
 * always white, so the colour must reach 4.5:1 (WCAG 1.4.3, normal text). Colour maths, not money: floats are fine.
 */
final class ThemeContrast
{
    public const MINIMUM = 4.5;

    public const PATTERN = '/^#[0-9A-Fa-f]{6}$/';

    public static function isHex(string $colour): bool
    {
        return preg_match(self::PATTERN, $colour) === 1;
    }

    public static function ratioAgainstWhite(string $colour): float
    {
        if (! self::isHex($colour)) {
            throw new \InvalidArgumentException('Expected a #RRGGBB colour.');
        }
        $luminance = 0.0;
        foreach ([[1, 0.2126], [3, 0.7152], [5, 0.0722]] as [$offset, $weight]) {
            $channel = hexdec(substr($colour, $offset, 2)) / 255;
            $linear = $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            $luminance += $weight * $linear;
        }

        return 1.05 / ($luminance + 0.05);
    }

    public static function passes(string $colour): bool
    {
        return self::isHex($colour) && self::ratioAgainstWhite($colour) >= self::MINIMUM;
    }
}
