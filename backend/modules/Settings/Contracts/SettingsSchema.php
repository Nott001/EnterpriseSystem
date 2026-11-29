<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

/** Registry where modules declare their settings (usually in their provider's boot()). */
interface SettingsSchema
{
    /** @throws \LogicException When the key is already defined differently. */
    public function define(SettingDefinition $definition): void;

    /** @throws \InvalidArgumentException When the key is not defined. */
    public function definition(string $group, string $key): SettingDefinition;
}
