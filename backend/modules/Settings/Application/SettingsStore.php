<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** Persistence port for sys_settings (implemented in Infrastructure). */
interface SettingsStore
{
    /** The stored JSON text, or null when no row exists. */
    public function find(string $group, string $key): ?string;
}
