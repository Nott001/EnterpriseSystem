<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;

final class InMemorySettingsSchema implements SettingsSchema
{
    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    public function define(SettingDefinition $definition): void
    {
        $id = self::id($definition->group, $definition->key);
        $existing = $this->definitions[$id] ?? null;
        if ($existing !== null && ! $existing->equals($definition)) {
            throw new \LogicException("Setting {$id} is already defined differently.");
        }

        $this->definitions[$id] = $existing ?? $definition;
    }

    public function definition(string $group, string $key): SettingDefinition
    {
        return $this->definitions[self::id($group, $key)]
            ?? throw new \InvalidArgumentException('Setting '.self::id($group, $key).' is not defined.');
    }

    public function group(string $group): array
    {
        return array_values(array_filter($this->definitions, fn (SettingDefinition $d) => $d->group === $group));
    }

    public function groups(): array
    {
        return array_values(array_unique(array_map(fn (SettingDefinition $d) => $d->group, array_values($this->definitions))));
    }

    public function has(string $group, string $key): bool
    {
        return isset($this->definitions[self::id($group, $key)]);
    }

    private static function id(string $group, string $key): string
    {
        return $group.'.'.$key;
    }
}
