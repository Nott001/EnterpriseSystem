<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Settings\Application\SettingsGroupStore;
use Modules\Settings\Application\StoredSetting;

final readonly class DatabaseSettingsGroupStore implements SettingsGroupStore
{
    private const TS = 'Y-m-d H:i:s.u';

    public function __construct(private ConnectionResolverInterface $db) {}

    public function rows(string $group, bool $lock = false): array
    {
        $query = $this->db->connection()->table('sys_settings')->where('group', $group)->select(['key', 'value', 'version']);
        if ($lock) {
            $query->lockForUpdate();
        }

        $rows = [];
        foreach ($query->get() as $row) {
            /** @var object{key: string, value: string, version: int|string} $row */
            $rows[(string) $row->key] = new StoredSetting((string) $row->value, (int) $row->version);
        }

        return $rows;
    }

    public function update(string $group, string $key, string $json, int $expectedVersion, ?string $updatedBy, \DateTimeImmutable $at): bool
    {
        return $this->db->connection()->table('sys_settings')
            ->where('group', $group)
            ->where('key', $key)
            ->where('version', $expectedVersion)
            ->update([
                'value' => $json,
                'version' => $expectedVersion + 1,
                'updated_by' => $updatedBy,
                'updated_at' => $at->format(self::TS),
            ]) === 1;
    }

    public function insert(string $group, string $key, string $json, ?string $updatedBy, \DateTimeImmutable $at): bool
    {
        try {
            return $this->db->connection()->table('sys_settings')->insert([
                'group' => $group,
                'key' => $key,
                'value' => $json,
                'version' => 1,
                'updated_by' => $updatedBy,
                'updated_at' => $at->format(self::TS),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
