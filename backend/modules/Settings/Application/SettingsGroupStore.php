<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** Persistence port for writing a whole settings group (implemented in Infrastructure). */
interface SettingsGroupStore
{
    /**
     * The group's stored rows, keyed by setting key. With $lock the rows (and the gap where missing keys
     * would go) are locked until the transaction ends.
     *
     * @return array<string, StoredSetting>
     */
    public function rows(string $group, bool $lock = false): array;

    /** Optimistic write: false when the row's version is no longer $expectedVersion. */
    public function update(string $group, string $key, string $json, int $expectedVersion, ?string $updatedBy, \DateTimeImmutable $at): bool;

    /** Creates the row at version 1: false when another writer created it first. */
    public function insert(string $group, string $key, string $json, ?string $updatedBy, \DateTimeImmutable $at): bool;
}
