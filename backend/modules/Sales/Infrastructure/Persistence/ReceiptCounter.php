<?php

declare(strict_types=1);

namespace Modules\Sales\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;

/**
 * The per-terminal receipt sequence (spec 09 §4): continuous, never reset. Call it inside the sale transaction:
 * the counter row stays locked until commit, so concurrent sales on one terminal get distinct, gapless numbers,
 * and a rolled-back sale gives its number back.
 */
final class ReceiptCounter
{
    public function next(string $terminalUlid): int
    {
        // One statement creates or increments the row and keeps it locked until commit (MySQL). A read-then-write
        // (insert-ignore, then SELECT … FOR UPDATE) deadlocks when writers race, as the concurrency test showed.
        DB::statement(
            'INSERT INTO pos_receipt_counters (terminal_ulid, last_seq) VALUES (?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(last_seq + 1)',
            [$terminalUlid],
        );

        return (int) DB::selectOne('SELECT LAST_INSERT_ID() AS seq')->seq;
    }
}
