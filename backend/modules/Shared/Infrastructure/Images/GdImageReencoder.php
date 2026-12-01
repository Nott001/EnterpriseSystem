<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Images;

use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\Images\InvalidImage;

/**
 * VAL-05 with the GD extension (ADR 027, moved to Shared by ADR 028 item 9). The type comes from the bytes:
 * finfo and getimagesizefromstring must agree on JPEG, PNG or WebP. Dimensions are checked before decoding so a
 * small file that expands to a huge bitmap can't exhaust memory. The pixels are copied into a fresh true-colour
 * canvas and written out again, which drops EXIF/GPS and anything hidden in or after the original file.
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
        $canvas = $this->resampled($bytes, $maxSide, keepAlpha: true);

        ob_start();
        $ok = imagepng($canvas, null, 9);

        return $this->output($ok, (string) ob_get_clean());
    }

    public function toJpeg(string $bytes, int $maxSide, int $quality = 85): string
    {
        $canvas = $this->resampled($bytes, $maxSide, keepAlpha: false);

        ob_start();
        $ok = imagejpeg($canvas, null, max(1, min(100, $quality)));

        return $this->output($ok, (string) ob_get_clean());
    }

    public function toWebp(string $bytes, int $maxSide, int $quality = 82): string
    {
        $canvas = $this->resampled($bytes, $maxSide, keepAlpha: true);

        ob_start();
        $ok = imagewebp($canvas, null, max(1, min(100, $quality)));

        return $this->output($ok, (string) ob_get_clean());
    }

    private function resampled(string $bytes, int $maxSide, bool $keepAlpha): \GdImage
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
        if (! $keepAlpha && $info[2] === IMAGETYPE_JPEG) {
            $source = $this->upright($source, JpegOrientation::read($bytes));
            [$width, $height] = [imagesx($source), imagesy($source)];
        }

        $scale = min(1.0, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        if ($canvas === false) {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }
        if ($keepAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        } else {
            // JPEG has no alpha: transparent pixels become white rather than black.
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        }
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    /** Applies EXIF orientation 1–8 (the tag itself is not copied to the output). */
    private function upright(\GdImage $image, int $orientation): \GdImage
    {
        $flip = in_array($orientation, [2, 4, 5, 7], true);
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270, // imagerotate turns anticlockwise; 6 means "rotate 90° clockwise to view"
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                $image = $rotated;
            }
        }
        if ($flip) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private function output(bool $ok, string $bytes): string
    {
        if (! $ok || $bytes === '') {
            throw new InvalidImage(self::NOT_AN_IMAGE);
        }

        return $bytes;
    }
}
