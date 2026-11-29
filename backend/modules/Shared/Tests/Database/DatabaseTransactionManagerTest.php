<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Infrastructure\DatabaseTransactionManager;

// Runs without the RefreshDatabase wrapper transaction so commit and rollback are real.

it('binds the TransactionManager to the database adapter as a singleton', function (): void {
    expect(app(TransactionManager::class))->toBeInstanceOf(DatabaseTransactionManager::class)
        ->and(app(TransactionManager::class))->toBe(app(TransactionManager::class));
});

it('runs the work inside a transaction and returns its result', function (): void {
    $level = null;
    $result = app(TransactionManager::class)->run(function () use (&$level): string {
        $level = DB::transactionLevel();

        return 'done';
    });

    expect($result)->toBe('done')
        ->and($level)->toBe(1)
        ->and(DB::transactionLevel())->toBe(0);
});

it('runs afterCommit callbacks only after the transaction commits', function (): void {
    $tm = app(TransactionManager::class);
    $log = [];

    $tm->run(function () use ($tm, &$log): void {
        $tm->afterCommit(function () use (&$log): void {
            $log[] = 'after-commit';
        });
        $log[] = 'work';
    });

    expect($log)->toBe(['work', 'after-commit']);
});

it('does not run afterCommit callbacks when the transaction rolls back', function (): void {
    $tm = app(TransactionManager::class);
    $ran = false;

    expect(fn () => $tm->run(function () use ($tm, &$ran): void {
        $tm->afterCommit(function () use (&$ran): void {
            $ran = true;
        });

        throw new LogicException('boom');
    }))->toThrow(LogicException::class, 'boom');

    expect($ran)->toBeFalse()
        ->and(DB::transactionLevel())->toBe(0);
});

it('runs afterCommit immediately when no transaction is open', function (): void {
    $ran = false;

    app(TransactionManager::class)->afterCommit(function () use (&$ran): void {
        $ran = true;
    });

    expect($ran)->toBeTrue();
});

it('waits for the outermost commit when transactions are nested', function (): void {
    $tm = app(TransactionManager::class);
    $log = [];

    $tm->run(function () use ($tm, &$log): void {
        $tm->run(function () use ($tm, &$log): void {
            $tm->afterCommit(function () use (&$log): void {
                $log[] = 'after-commit';
            });
        });
        $log[] = 'inner committed';
    });

    expect($log)->toBe(['inner committed', 'after-commit']);
});
