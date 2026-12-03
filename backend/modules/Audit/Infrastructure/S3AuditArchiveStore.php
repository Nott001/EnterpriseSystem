<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Support\Facades\Storage;
use Modules\Audit\Application\AuditArchiveStore;

/** The `backups` disk (spec 13). Writes only, so the runtime role needs no read or delete permission. */
final class S3AuditArchiveStore implements AuditArchiveStore
{
    public function put(string $key, mixed $contents): void
    {
        if (Storage::disk('backups')->put($key, $contents) === false) {
            throw new \RuntimeException("Could not write {$key}.");
        }
    }
}
