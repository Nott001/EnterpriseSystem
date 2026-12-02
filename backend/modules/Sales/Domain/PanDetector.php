<?php

declare(strict_types=1);

namespace Modules\Sales\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * VAL-08 / PCI-02: finds card numbers typed into free text. A run of digits, optionally split by single spaces or
 * hyphens, that has 13 to 19 digits and passes Luhn counts as a card number. Longer runs are not searched inside,
 * which keeps long reference numbers usable.
 */
final class PanDetector
{
    public const CODE = 'PAN_DETECTED';

    public static function contains(string $text): bool
    {
        preg_match_all('/\d(?:[ -]?\d)*/', $text, $runs);
        foreach ($runs[0] as $run) {
            $digits = preg_replace('/\D/', '', $run) ?? '';
            $length = strlen($digits);
            if ($length >= 13 && $length <= 19 && self::luhn($digits)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string|null>  $fields  Field name => value. The values never reach the message or logs.
     */
    public static function assertClean(array $fields): void
    {
        foreach ($fields as $field => $value) {
            if ($value !== null && self::contains($value)) {
                $message = 'Remove the card number. This app never records card numbers.';

                throw new DomainRuleViolation(self::CODE, $message, ['field' => $field, 'errors' => [$field => [$message]]]);
            }
        }
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }
}
