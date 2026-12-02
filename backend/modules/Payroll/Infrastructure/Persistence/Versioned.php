<?php

declare(strict_types=1);

namespace Modules\Payroll\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Domain\Clock;

/**
 * Saves a row with an optimistic-lock column (01b §4.6): inserts start at 1; updates run
 * `UPDATE … WHERE id = ? AND <column> = ?` and bump it, so a concurrent edit gives 412.
 * `pay_rule_sets` uses `row_version`, because its `version` is the rule set's own version number.
 */
final readonly class Versioned
{
    public function __construct(private Clock $clock) {}

    public function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s.u');
    }

    /** $force bumps the version even when no column changed (the entry's lines changed). */
    public function save(Model $model, string $column = 'version', bool $force = false): void
    {
        $now = $this->now();
        if (! $model->exists) {
            $model->setAttribute($column, 1);
            $model->setAttribute('created_at', $now);
            $model->setAttribute('updated_at', $now);
            $model->save();

            return;
        }
        $dirty = $model->getDirty();
        if ($dirty === [] && ! $force) {
            return;
        }
        $expected = (int) $model->getAttribute($column);
        $values = $dirty;
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
        }
        $values[$column] = $expected + 1;
        $values['updated_at'] = $now;
        $updated = $model->newQuery()->whereKey($model->getKey())->where($column, $expected)->update($values);
        if ($updated !== 1) {
            throw new PreconditionFailed;
        }
        $model->forceFill([$column => $expected + 1, 'updated_at' => $now])->syncOriginal();
    }
}
