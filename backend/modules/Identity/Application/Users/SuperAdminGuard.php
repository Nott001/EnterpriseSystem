<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Roles\SuperAdminRules;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;

/**
 * AC-06 under concurrency (Review Focus 3). Changes that can alter the number of active Super Admins run one
 * at a time behind a MySQL named lock taken before their transaction starts and released after it ends. The
 * transaction's first read therefore happens after the previous change committed, so the count it sees (under
 * REPEATABLE READ) already includes that change. A row lock on iam_roles is not possible: app_rw may not
 * lock reference tables (AC-02 grants).
 */
final readonly class SuperAdminGuard
{
    private const WAIT_SECONDS = 10;

    public function __construct(
        private UserRepository $users,
        private TransactionManager $transactions,
    ) {}

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function serialised(callable $work): mixed
    {
        $name = 'iam_super_admins:'.substr(hash('sha256', (string) DB::connection()->getDatabaseName()), 0, 32);
        $acquired = DB::selectOne('SELECT GET_LOCK(?, ?) AS acquired', [$name, self::WAIT_SECONDS]);
        if ((int) ($acquired->acquired ?? 0) !== 1) {
            throw new Conflict('CONCURRENT_UPDATE', 'Another account change is in progress. Try again in a moment.');
        }

        try {
            return $this->transactions->run($work);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }

    /**
     * Call inside serialised(), with the target row locked.
     *
     * @param  int  $delta  change in active Super Admins this action makes (-1, 0 or +1)
     */
    public function assertChange(int $delta): void
    {
        if ($delta !== 0) {
            SuperAdminRules::assertCountAfterChange($this->users->activeSuperAdminCount() + $delta);
        }
    }
}
