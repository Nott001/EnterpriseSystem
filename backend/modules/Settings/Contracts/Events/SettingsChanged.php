<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts\Events;

/** Dispatched after a setting is written; readers drop the cached value for the key. */
final readonly class SettingsChanged
{
    public function __construct(
        public string $group,
        public string $key,
    ) {}
}
