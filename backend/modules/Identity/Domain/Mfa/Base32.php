<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Mfa;

/** RFC 4648 base32, unpadded on output; decoding accepts lowercase and trailing padding. */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            if ($char === '') {
                continue;
            }
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if ($chunk === '') {
                continue;
            }
            $out .= substr(self::ALPHABET, (int) bindec(str_pad($chunk, 5, '0')), 1);
        }

        return $out;
    }

    public static function decode(string $text): string
    {
        $text = rtrim(strtoupper($text), '=');
        $bits = '';
        foreach (str_split($text) as $char) {
            if ($char === '') {
                continue;
            }
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) {
                throw new \InvalidArgumentException('Not a base32 string.');
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
