<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Modules\Settings\Application\CompanyLogoStorage;

/**
 * The logo on the s3 disk (MinIO locally, ADR 007) at media/company/<32 random hex>.png, private visibility;
 * the API serves it. Only keys of that exact shape are read or deleted, whatever the setting holds.
 */
final class S3CompanyLogoStorage implements CompanyLogoStorage
{
    private const DISK = 's3';

    private const KEY_PATTERN = '#^media/company/[0-9a-f]{32}\.png$#';

    public function put(string $png): string
    {
        $key = 'media/company/'.bin2hex(random_bytes(16)).'.png';
        Storage::disk(self::DISK)->put($key, $png, ['visibility' => 'private', 'ContentType' => 'image/png']);

        return $key;
    }

    public function get(string $key): ?string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }
        try {
            return Storage::disk(self::DISK)->get($key);
        } catch (FileNotFoundException|UnableToReadFile) {
            return null;
        }
    }

    public function delete(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key) === 1) {
            Storage::disk(self::DISK)->delete($key);
        }
    }
}
