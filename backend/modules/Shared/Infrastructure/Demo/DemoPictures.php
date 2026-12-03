<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Demo;

use GdImage;
use RuntimeException;

/**
 * Drawn pictures for the staging demo data (ADR 038): illustrated avatars and product tiles, made with GD. No real
 * person or product is pictured. The same name always gives the same picture.
 */
final class DemoPictures
{
    private const SIZE = 480;

    private const BACKGROUNDS = [[0xE3, 0xF2, 0xFD], [0xFC, 0xE4, 0xEC], [0xE8, 0xF5, 0xE9], [0xFF, 0xF3, 0xE0], [0xED, 0xE7, 0xF6], [0xE0, 0xF7, 0xFA]];

    private const SKIN = [[0xF1, 0xC2, 0x7D], [0xE0, 0xAC, 0x69], [0xC6, 0x86, 0x42], [0x8D, 0x55, 0x24], [0xFF, 0xDB, 0xAC]];

    private const HAIR = [[0x2C, 0x22, 0x2B], [0x4E, 0x34, 0x2E], [0x6D, 0x4C, 0x41], [0x21, 0x21, 0x21], [0x8D, 0x6E, 0x63]];

    private const FOOD = [[0x8D, 0x5A, 0x2B], [0xEF, 0x8F, 0x3A], [0xD9, 0xA4, 0x41], [0xC0, 0x39, 0x2B], [0x55, 0x8B, 0x2F], [0xA1, 0x4A, 0x1F]];

    private const CLOTHES = [[0x1F, 0x4E, 0x79], [0xB3, 0x26, 0x1E], [0x2E, 0x7D, 0x32], [0x6A, 0x1B, 0x9A], [0x45, 0x5A, 0x64], [0xEF, 0x6C, 0x00]];

    /** A head-and-shoulders avatar as PNG bytes. */
    public static function avatar(string $name): string
    {
        $h = self::hash($name);
        $img = self::canvas(self::pick(self::BACKGROUNDS, $h));
        $skin = self::color($img, self::pick(self::SKIN, $h >> 3));
        $hair = self::color($img, self::pick(self::HAIR, $h >> 6));
        $clothes = self::color($img, self::pick(self::CLOTHES, $h >> 9));
        $c = intdiv(self::SIZE, 2);

        imagefilledellipse($img, $c, 470, 380, 300, $clothes);   // shoulders
        imagefilledrectangle($img, $c - 38, 250, $c + 38, 330, $skin); // neck
        if (($h >> 12) % 2 === 0) {                               // longer hair behind the head
            imagefilledellipse($img, $c, 230, 230, 260, $hair);
        }
        imagefilledellipse($img, $c, 200, 190, 220, $skin);       // face
        imagefilledarc($img, $c, 170, 200, 160, 180, 360, $hair, IMG_ARC_PIE); // hair on top
        $eye = self::color($img, [0x26, 0x32, 0x38]);
        imagefilledellipse($img, $c - 38, 210, 18, 22, $eye);
        imagefilledellipse($img, $c + 38, 210, 18, 22, $eye);
        imagesetthickness($img, 6);
        imagearc($img, $c, 245, 70, 40, 20, 160, $eye);            // smile

        return self::png($img);
    }

    /** A product tile as PNG bytes; the kind is chosen from the SKU prefix. */
    public static function product(string $sku, string $name): string
    {
        $h = self::hash($sku.$name);
        $img = self::canvas(self::pick(self::BACKGROUNDS, $h));
        $accent = self::color($img, self::pick(self::CLOTHES, $h >> 4));
        $white = self::color($img, [0xFF, 0xFF, 0xFF]);
        $dark = self::color($img, [0x37, 0x47, 0x4F]);
        $c = intdiv(self::SIZE, 2);

        if (str_starts_with($sku, 'DRK')) {
            imagefilledpolygon($img, [150, 110, 330, 110, 300, 400, 180, 400], $white);  // glass
            imagefilledpolygon($img, [160, 180, 320, 180, 298, 390, 182, 390], $accent); // drink
            imagefilledrectangle($img, 262, 60, 278, 200, $dark);                         // straw
        } elseif (str_starts_with($sku, 'BK')) {
            imagefilledrectangle($img, 130, 70, 350, 410, $accent);                       // cover
            imagefilledrectangle($img, 130, 70, 160, 410, $dark);                         // spine
            imagefilledrectangle($img, 190, 130, 320, 150, $white);                       // title lines
            imagefilledrectangle($img, 190, 170, 290, 185, $white);
        } elseif (str_starts_with($sku, 'PZ')) {
            imagefilledellipse($img, $c, $c, 360, 360, self::color($img, [0xD9, 0x9A, 0x4E])); // crust
            imagefilledellipse($img, $c, $c, 310, 310, self::color($img, [0xF4, 0xD0, 0x3F])); // cheese
            $topping = self::color($img, [0xB7, 0x1C, 0x1C]);
            foreach ([[-70, -60], [60, -80], [0, 0], [-90, 60], [80, 50], [10, 100]] as [$dx, $dy]) {
                imagefilledellipse($img, $c + $dx, $c + $dy, 50, 50, $topping);
            }
        } else {
            imagefilledellipse($img, $c, $c + 20, 380, 380, $white);                     // plate
            imagefilledellipse($img, $c, $c + 20, 300, 300, self::color($img, [0xEC, 0xEF, 0xF1]));
            imagefilledellipse($img, $c - 50, $c, 170, 130, self::color($img, self::pick(self::FOOD, $h >> 2))); // food
            imagefilledellipse($img, $c + 60, $c + 50, 140, 110, self::color($img, [0xFF, 0xF8, 0xE1]));
        }

        return self::png($img);
    }

    private static function hash(string $s): int
    {
        return (int) hexdec(substr(hash('sha256', $s), 0, 7));
    }

    /**
     * @param  list<array{int<0, 255>, int<0, 255>, int<0, 255>}>  $list
     * @return array{int<0, 255>, int<0, 255>, int<0, 255>}
     */
    private static function pick(array $list, int $h): array
    {
        return $list[$h % count($list)];
    }

    /** @param array{int<0, 255>, int<0, 255>, int<0, 255>} $rgb */
    private static function canvas(array $rgb): GdImage
    {
        $img = imagecreatetruecolor(self::SIZE, self::SIZE) ?: throw new RuntimeException('GD could not create an image.');
        imagefill($img, 0, 0, self::color($img, $rgb));

        return $img;
    }

    /** @param array{int<0, 255>, int<0, 255>, int<0, 255>} $rgb */
    private static function color(GdImage $img, array $rgb): int
    {
        return (int) imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
    }

    private static function png(GdImage $img): string
    {
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
