<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

/** One transaction boundary per use case (01 §3). */
interface TransactionManager
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(callable $work): mixed;

    /** Runs the callback after the current transaction commits (immediately if none is open). */
    public function afterCommit(callable $callback): void;
}
