<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Images;

/**
 * Reads the EXIF Orientation tag (0x0112) from a JPEG's APP1 segment without the exif extension. Returns 1
 * ("upright") for anything missing, malformed or out of range. Read-only: nothing here is copied to the output.
 */
final class JpegOrientation
{
    public static function read(string $jpeg): int
    {
        $length = strlen($jpeg);
        if ($length < 4 || substr($jpeg, 0, 2) !== "\xFF\xD8") {
            return 1;
        }

        $offset = 2;
        while ($offset + 4 <= $length) {
            if ($jpeg[$offset] !== "\xFF") {
                return 1;
            }
            $marker = ord($jpeg[$offset + 1]);
            if ($marker === 0xDA || $marker === 0xD9) { // start of scan / end of image: no more metadata
                return 1;
            }
            $segment = self::u16($jpeg, $offset + 2, false);
            if ($segment < 2 || $offset + 2 + $segment > $length) {
                return 1;
            }
            if ($marker === 0xE1 && substr($jpeg, $offset + 4, 6) === "Exif\0\0") {
                return self::fromTiff(substr($jpeg, $offset + 10, $segment - 8));
            }
            $offset += 2 + $segment;
        }

        return 1;
    }

    private static function fromTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }
        $little = match (substr($tiff, 0, 2)) {
            'II' => true,
            'MM' => false,
            default => null,
        };
        if ($little === null) {
            return 1;
        }

        $ifd = self::u32($tiff, 4, $little);
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $entries = self::u16($tiff, $ifd, $little);
        for ($i = 0; $i < $entries; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                return 1;
            }
            if (self::u16($tiff, $entry, $little) === 0x0112) {
                $value = self::u16($tiff, $entry + 8, $little);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private static function u16(string $bytes, int $at, bool $little): int
    {
        $v = unpack($little ? 'v' : 'n', substr($bytes, $at, 2));

        return is_array($v) ? (int) $v[1] : 0;
    }

    private static function u32(string $bytes, int $at, bool $little): int
    {
        $v = unpack($little ? 'V' : 'N', substr($bytes, $at, 4));

        return is_array($v) ? (int) $v[1] : 0;
    }
}
