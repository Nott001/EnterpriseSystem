<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Modules\Catalog\Application\Images\CatalogImageStorage;

/**
 * Catalog images on the s3 disk (MinIO locally, ADR 007) at media/catalog/<32 random hex> plus -<size>.webp,
 * private visibility; the API serves them. Only keys of that exact shape are read or deleted.
 */
final class S3CatalogImageStorage implements CatalogImageStorage
{
    private const DISK = 's3';

    private const KEY_PATTERN = '#^media/catalog/[0-9a-f]{32}$#';

    public function put(array $renditions): string
    {
        $key = 'media/catalog/'.bin2hex(random_bytes(16));
        $disk = Storage::disk(self::DISK);
        $written = [];
        try {
            foreach ($renditions as $size => $bytes) {
                $disk->put(self::object($key, $size), $bytes, ['visibility' => 'private', 'ContentType' => 'image/webp']);
                $written[] = self::object($key, $size);
            }
        } catch (\Throwable $e) {
            $disk->delete($written);
            throw $e;
        }

        return $key;
    }

    public function get(string $key, int $size): ?string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }
        try {
            return Storage::disk(self::DISK)->get(self::object($key, $size));
        } catch (FileNotFoundException|UnableToReadFile) {
            return null;
        }
    }

    public function delete(string $key, array $sizes): void
    {
        if (preg_match(self::KEY_PATTERN, $key) === 1) {
            Storage::disk(self::DISK)->delete(array_map(fn (int $size) => self::object($key, $size), $sizes));
        }
    }

    private static function object(string $key, int $size): string
    {
        return "{$key}-{$size}.webp";
    }
}
