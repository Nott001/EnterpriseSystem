<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** One sys_settings row: the JSON text as stored and its version. */
final readonly class StoredSetting
{
    public function __construct(
        public string $json,
        public int $version,
    ) {}
}
