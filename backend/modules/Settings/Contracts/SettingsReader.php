<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

interface SettingsReader
{
    /**
     * The stored value, or the definition's default when nothing valid is stored. Cached for the
     * rest of the request; SettingsChanged clears the key.
     *
     * @throws \InvalidArgumentException When the key was never defined in the SettingsSchema.
     */
    public function get(string $group, string $key): mixed;
}
