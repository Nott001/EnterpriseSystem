<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\TransactionManager;

/** Transactions on the default (app_rw) connection. */
final class DatabaseTransactionManager implements TransactionManager
{
    public function run(callable $work): mixed
    {
        return DB::transaction(static fn (): mixed => $work());
    }

    public function afterCommit(callable $callback): void
    {
        DB::afterCommit($callback);
    }
}
