<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Closure;
use Modules\Shared\Domain\PanDetector;

/** VAL-08 for free text on privacy forms. */
final class NoPan
{
    public static function rule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && PanDetector::containsPan($value)) {
                $fail('Remove the card number. Card numbers are never stored.');
            }
        };
    }
}
