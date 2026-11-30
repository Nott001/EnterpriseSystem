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

    /** @return list<SettingDefinition> The group's definitions in the order they were defined (empty when unknown). */
    public function group(string $group): array;

    /** @return list<string> Every group that has at least one definition, in first-defined order. */
    public function groups(): array;
}
