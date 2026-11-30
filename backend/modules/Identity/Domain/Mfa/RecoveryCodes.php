<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Mfa;

/** Ten single-use codes, XXXXX-XXXXX, from an alphabet without look-alike characters (0/O, 1/I). */
final class RecoveryCodes
{
    public const COUNT = 10;

    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /** @return list<string> */
    public static function generate(): array
    {
        $codes = [];
        while (count($codes) < self::COUNT) {
            $code = self::randomPart().'-'.self::randomPart();
            $codes[$code] = true;
        }

        return array_keys($codes);
    }

    public static function normalise(string $input): string
    {
        $clean = strtoupper((string) preg_replace('/[\s-]/', '', $input));

        return strlen($clean) === 10 ? substr($clean, 0, 5).'-'.substr($clean, 5) : $clean;
    }

    private static function randomPart(): string
    {
        $part = '';
        for ($i = 0; $i < 5; $i++) {
            $part .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $part;
    }
}
