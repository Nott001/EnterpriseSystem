<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Domain\Clock;

/**
 * Saves a row with a VER column (01b §4.6): inserts start at version 1; updates run
 * `UPDATE … WHERE id = ? AND version = ?` and bump the version, so a concurrent edit gives 412.
 */
final readonly class Versioned
{
    public function __construct(private Clock $clock) {}

    public function save(Model $model): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        if (! $model->exists) {
            $model->setAttribute('version', 1);
            $model->setAttribute('created_at', $now);
            $model->setAttribute('updated_at', $now);
            $model->save();

            return;
        }
        $dirty = $model->getDirty();
        if ($dirty === []) {
            return;
        }
        $this->bump($model, $now, $dirty);
    }

    /** Bumps the version even when no column of the row changed (child rows changed: modifiers, items, links). */
    public function touch(Model $model): void
    {
        $this->bump($model, $this->clock->now()->format('Y-m-d H:i:s.u'), $model->getDirty());
    }

    /** @param array<string, mixed> $dirty */
    private function bump(Model $model, string $now, array $dirty): void
    {
        $expected = (int) $model->getAttribute('version');
        $values = $dirty;
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
        }
        // Casted attributes in getDirty() are already in storage form; arrays above are a safety net.
        $values['version'] = $expected + 1;
        $values['updated_at'] = $now;
        $updated = $model->newQuery()->whereKey($model->getKey())->where('version', $expected)->update($values);
        if ($updated !== 1) {
            throw new PreconditionFailed;
        }
        $model->forceFill(['version' => $expected + 1, 'updated_at' => $now])->syncOriginal();
    }
}
