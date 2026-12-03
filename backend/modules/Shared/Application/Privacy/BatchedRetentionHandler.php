<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\TransactionManager;
use stdClass;

/** Batch helper for retention handlers: selects eligible rows, then changes them one transaction per batch. */
abstract class BatchedRetentionHandler implements RetentionHandler
{
    public function __construct(protected readonly TransactionManager $transactions) {}

    /** @param  callable(Collection<int, stdClass>): void  $apply */
    protected function updateInBatches(Builder $query, string $table, string $key, int $batch, callable $apply): int
    {
        $total = 0;

        while (true) {
            $rows = (clone $query)->orderBy($key)->limit($batch)->get();
            if ($rows->isEmpty()) {
                break;
            }

            $this->transactions->run(static fn () => $apply($rows));
            $ids = $rows->pluck(self::column($key))->all();
            $query->whereNotIn($key, $ids);
            $total += count($ids);
        }

        return $total;
    }

    protected function deleteInBatches(Builder $query, string $table, string $key, int $batch): int
    {
        $total = 0;

        while (true) {
            $ids = (clone $query)->orderBy($key)->limit($batch)->pluck(self::column($key))->all();
            if ($ids === []) {
                break;
            }

            $this->transactions->run(static fn () => DB::table($table)->whereIn($key, $ids)->delete());
            $query->whereNotIn($key, $ids);
            $total += count($ids);
        }

        return $total;
    }

    private static function column(string $key): string
    {
        $parts = explode('.', $key);

        return (string) end($parts);
    }
}
