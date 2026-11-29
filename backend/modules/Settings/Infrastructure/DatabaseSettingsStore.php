<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Modules\Settings\Application\SettingsStore;

final class DatabaseSettingsStore implements SettingsStore
{
    public function __construct(private readonly ConnectionResolverInterface $db) {}

    public function find(string $group, string $key): ?string
    {
        $value = $this->db->connection()->table('sys_settings')
            ->where('group', $group)
            ->where('key', $key)
            ->value('value');

        return $value === null ? null : (string) $value;
    }
}
