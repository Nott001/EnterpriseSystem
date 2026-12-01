<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Modules\Employees\Application\Photos\EmployeePhotoStorage;

/**
 * Photos on the s3 disk (MinIO locally, ADR 007) at media/employees/<32 random hex>.jpg plus …-thumb.jpg,
 * private visibility; the API serves them. Only keys of that exact shape are read or deleted.
 */
final class S3EmployeePhotoStorage implements EmployeePhotoStorage
{
    private const DISK = 's3';

    private const KEY_PATTERN = '#^media/employees/[0-9a-f]{32}\.jpg$#';

    public function put(string $fullJpeg, string $thumbJpeg): string
    {
        $key = 'media/employees/'.bin2hex(random_bytes(16)).'.jpg';
        $disk = Storage::disk(self::DISK);
        $disk->put($key, $fullJpeg, ['visibility' => 'private', 'ContentType' => 'image/jpeg']);
        try {
            $disk->put(self::thumbKey($key), $thumbJpeg, ['visibility' => 'private', 'ContentType' => 'image/jpeg']);
        } catch (\Throwable $e) {
            $disk->delete($key);
            throw $e;
        }

        return $key;
    }

    public function get(string $key, bool $thumbnail): ?string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }
        try {
            return Storage::disk(self::DISK)->get($thumbnail ? self::thumbKey($key) : $key);
        } catch (FileNotFoundException|UnableToReadFile) {
            return null;
        }
    }

    public function delete(string $key): void
    {
        if (preg_match(self::KEY_PATTERN, $key) === 1) {
            Storage::disk(self::DISK)->delete([$key, self::thumbKey($key)]);
        }
    }

    private static function thumbKey(string $key): string
    {
        return substr($key, 0, -4).'-thumb.jpg';
    }
}
