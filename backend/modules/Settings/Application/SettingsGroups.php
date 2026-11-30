<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Shared\Application\Exceptions\NotFound;

/**
 * The groups the settings API exposes (CoreSettings::GROUPS) and how a group's effective values and ETag are
 * derived from its rows. A key without a row has version 0 and its default value; a stored value that no
 * longer satisfies its definition also reads as the default (as CachedSettingsReader does).
 */
final readonly class SettingsGroups
{
    public function __construct(private SettingsSchema $schema) {}

    /**
     * @return list<SettingDefinition>
     *
     * @throws NotFound SETTINGS_GROUP_UNKNOWN for a group the API doesn't expose.
     */
    public function definitions(string $group): array
    {
        if (! in_array($group, CoreSettings::GROUPS, true)) {
            throw new NotFound('SETTINGS_GROUP_UNKNOWN', 'There is no settings group with this name.');
        }

        return $this->schema->group($group);
    }

    /**
     * @param  array<string, StoredSetting>  $rows
     */
    public function view(string $group, array $rows): SettingsGroupView
    {
        $values = [];
        foreach ($this->definitions($group) as $definition) {
            $values[$definition->key] = self::effectiveValue($definition, $rows[$definition->key] ?? null);
        }

        return new SettingsGroupView($group, $values, $this->etag($group, $rows));
    }

    /**
     * `"` + SHA-256 hex of the key-sorted `key:version` lines + `"` (spec 06 plan, Global Constraints).
     *
     * @param  array<string, StoredSetting>  $rows
     */
    public function etag(string $group, array $rows): string
    {
        $pairs = [];
        foreach ($this->definitions($group) as $definition) {
            $pairs[$definition->key] = $definition->key.':'.($rows[$definition->key]->version ?? 0);
        }
        ksort($pairs, SORT_STRING);

        return '"'.hash('sha256', implode("\n", $pairs)).'"';
    }

    public static function effectiveValue(SettingDefinition $definition, ?StoredSetting $row): mixed
    {
        if ($row === null) {
            return $definition->default;
        }
        try {
            $value = json_decode($row->json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $definition->default;
        }

        return $definition->accepts($value) ? $value : $definition->default;
    }
}
