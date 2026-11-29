<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\SettingsReader;
use Modules\Settings\Contracts\SettingsSchema;
use Psr\Log\LoggerInterface;

/** Validated reads with a per-request cache (bound as a scoped instance). */
final class CachedSettingsReader implements SettingsReader
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(
        private readonly SettingsSchema $schema,
        private readonly SettingsStore $store,
        private readonly LoggerInterface $logger,
    ) {}

    public function get(string $group, string $key): mixed
    {
        $definition = $this->schema->definition($group, $key);
        $id = $group.'.'.$key;

        if (array_key_exists($id, $this->cache)) {
            return $this->cache[$id];
        }

        $value = $definition->default;
        $json = $this->store->find($group, $key);
        if ($json !== null) {
            $stored = json_decode($json, true);
            if ((json_last_error() === JSON_ERROR_NONE) && $definition->accepts($stored)) {
                $value = $stored;
            } else {
                // Never log the stored value: settings may be confidential.
                $this->logger->warning('Stored setting failed its definition; using the default.', [
                    'group' => $group,
                    'key' => $key,
                ]);
            }
        }

        return $this->cache[$id] = $value;
    }

    public function forget(string $group, string $key): void
    {
        unset($this->cache[$group.'.'.$key]);
    }
}
