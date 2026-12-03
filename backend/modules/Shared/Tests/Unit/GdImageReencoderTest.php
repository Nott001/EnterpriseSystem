<?php

declare(strict_types=1);

use Modules\Shared\Application\Images\InvalidImage;
use Modules\Shared\Infrastructure\Images\GdImageReencoder;
use Modules\Shared\Infrastructure\Images\JpegOrientation;

pest()->group('control:VAL-05');

/** A JPEG built with GD, wider than tall, with an optional APP1 Exif segment carrying orientation and a GPS marker. */
function reencoderJpeg(int $width = 60, int $height = 20, ?int $orientation = null, bool $bigEndian = true): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    if ($orientation === null) {
        return $jpeg;
    }

    $u16 = fn (int $v): string => pack($bigEndian ? 'n' : 'v', $v);
    $u32 = fn (int $v): string => pack($bigEndian ? 'N' : 'V', $v);
    // TIFF header, IFD0 at offset 8 with one entry: Orientation (SHORT, count 1), then the GPS marker text.
    $tiff = ($bigEndian ? 'MM' : 'II').$u16(42).$u32(8).$u16(1)
        .$u16(0x0112).$u16(3).$u32(1).$u16($orientation).$u16(0).$u32(0)
        .'GPSLatitude=14.5995N;SECRET-GPS-MARKER';
    $payload = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
}

it('re-encodes a JPEG to a JPEG within the size limit and drops the EXIF segment', function (): void {
    $out = (new GdImageReencoder)->toJpeg(reencoderJpeg(1600, 400, orientation: 1), 800);
    $info = getimagesizefromstring($out);

    expect($info[2])->toBe(IMAGETYPE_JPEG)
        ->and([$info[0], $info[1]])->toBe([800, 200])
        ->and($out)->not->toContain('SECRET-GPS-MARKER')
        ->and($out)->not->toContain("Exif\0\0");
});

it('turns a photo upright from its EXIF orientation', function (int $orientation, bool $bigEndian, array $size): void {
    $out = (new GdImageReencoder)->toJpeg(reencoderJpeg(60, 20, $orientation, $bigEndian), 800);
    $info = getimagesizefromstring($out);

    expect([$info[0], $info[1]])->toBe($size);
})->with([
    'upright' => [1, true, [60, 20]],
    'rotated 180' => [3, true, [60, 20]],
    'rotated 90 clockwise (big-endian)' => [6, true, [20, 60]],
    'rotated 90 clockwise (little-endian)' => [6, false, [20, 60]],
    'rotated 90 anticlockwise' => [8, true, [20, 60]],
]);

it('reads orientation 1 from anything malformed', function (string $bytes): void {
    expect(JpegOrientation::read($bytes))->toBe(1);
})->with([
    'empty' => '',
    'not a JPEG' => 'GIF89a....',
    'truncated segment' => "\xFF\xD8\xFF\xE1\xFF\xFF".'Exif',
    'orientation 9' => fn () => reencoderJpeg(10, 10, 9),
]);

it('rejects a PHP file named like a JPEG and keeps refusing other types', function (): void {
    expect(fn () => (new GdImageReencoder)->toJpeg('<?php system($_GET["c"]); ?>', 800))->toThrow(InvalidImage::class)
        ->and(fn () => (new GdImageReencoder)->toJpeg('GIF89a'.str_repeat("\0", 20), 800))->toThrow(InvalidImage::class);
});

it('fills transparency with white when converting a PNG to JPEG', function (): void {
    $png = imagecreatetruecolor(4, 4);
    imagesavealpha($png, true);
    imagefill($png, 0, 0, (int) imagecolorallocatealpha($png, 0, 0, 0, 127));
    ob_start();
    imagepng($png);
    $out = (new GdImageReencoder)->toJpeg((string) ob_get_clean(), 800);

    $decoded = imagecreatefromstring($out);
    $rgb = imagecolorat($decoded, 2, 2);
    expect(($rgb >> 16) & 0xFF)->toBeGreaterThan(240);
});

it('re-encodes to WebP within the size limit without the EXIF segment', function (): void {
    $out = (new GdImageReencoder)->toWebp(reencoderJpeg(1600, 400, orientation: 1), 480);
    $info = getimagesizefromstring($out);

    expect($info[2])->toBe(IMAGETYPE_WEBP)
        ->and([$info[0], $info[1]])->toBe([480, 120])
        ->and($out)->not->toContain('SECRET-GPS-MARKER');
});

it('refuses a non-image when asked for WebP', function (): void {
    expect(fn () => (new GdImageReencoder)->toWebp('<?php echo 1;', 160))->toThrow(InvalidImage::class);
});
