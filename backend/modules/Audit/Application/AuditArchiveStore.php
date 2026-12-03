<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** Where the daily audit export goes (implemented in Infrastructure). The application may only add objects. */
interface AuditArchiveStore
{
    /** @param  string|resource  $contents */
    public function put(string $key, mixed $contents): void;
}
