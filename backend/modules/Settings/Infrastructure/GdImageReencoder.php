<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use Modules\Settings\Application\ImageReencoder;
use Modules\Settings\Application\InvalidImage;

/**
 * VAL-05 with the GD extension (ADR 027). The type comes from the bytes: finfo and getimagesizefromstring must
 * agree on JPEG, PNG or WebP. Dimensions are checked before decoding so a small file that expands to a huge
 * bitmap can't exhaust memory. The pixels are copied into a fresh true-colour canvas and written as PNG, which
 * drops EXIF/GPS and anything hidden in or after the original file.
 */
final class GdImageReencoder implements ImageReencoder
{
    private const TYPES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    /** Largest side and pixel count we decode (a 25 MP bitmap is ~100 MB in GD). */
    private const MAX_DECODE_SIDE = 8000;

    private const MAX_DECODE_PIXELS = 25_000_000;

    private const NOT_AN_IMAGE = 'Upload a JPEG, PNG or WebP image.';

    public function toPng(string $bytes, int $maxSide): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! isset(self::TYPES[$info[2]]) || self::TYPES[$info[2]] !== $mime) {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        if ($width < 1 || $height < 1) {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }
        if ($width > self::MAX_DECODE_SIDE || $height > self::MAX_DECODE_SIDE || $width * $height > self::MAX_DECODE_PIXELS) {
            throw new InvalidImage('The image is too large. Use one up to 8000 pixels on each side.');
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }

        $scale = min(1.0, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        if ($canvas === false) {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();
        if (! $ok || $png === '') {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }

        return $png;
    }
}
