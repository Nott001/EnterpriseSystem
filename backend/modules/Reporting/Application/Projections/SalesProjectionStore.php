<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Illuminate\Support\Facades\DB;

/**
 * Writes SalesDelta rows. add() upserts (snapshots on insert, counters summed); subtract() lowers counters on rows
 * that must exist, since counters are unsigned and a negative insert would fail (ADR 035 item 3).
 */
final class SalesProjectionStore
{
    public const TABLES = ['daily' => 'rpt_sales_daily', 'product' => 'rpt_sales_product_daily', 'discount' => 'rpt_sales_discount_daily', 'payment' => 'rpt_sales_payment_daily'];

    public function add(SalesDelta $delta): void
    {
        foreach (self::TABLES as $name => $table) {
            foreach ($delta->{$name} as $row) {
                $counters = array_diff_key($row, array_flip([...SalesDelta::keyOf($name), ...SalesDelta::snapshotOf($name)]));
                $columns = array_keys($row);
                $updates = implode(', ', array_map(fn (string $c) => "`{$c}` = `{$table}`.`{$c}` + new.`{$c}`", array_keys($counters)));
                DB::insert(sprintf('INSERT INTO `%s` (%s) VALUES (%s) AS new ON DUPLICATE KEY UPDATE %s', $table,
                    implode(', ', array_map(fn (string $c) => "`{$c}`", $columns)), implode(', ', array_fill(0, count($columns), '?')), $updates,
                ), array_values($row));
            }
        }
    }

    /** @throws \RuntimeException When a row to lower does not exist yet. */
    public function subtract(SalesDelta $delta): void
    {
        foreach (self::TABLES as $name => $table) {
            foreach ($delta->{$name} as $row) {
                $key = array_intersect_key($row, array_flip(SalesDelta::keyOf($name)));
                $counters = array_diff_key($row, array_flip([...SalesDelta::keyOf($name), ...SalesDelta::snapshotOf($name)]));
                if (self::shift($table, $key, $counters, '-') === 0) {
                    throw new \RuntimeException("The {$table} row to reverse is missing.");
                }
            }
        }
    }

    /**
     * Raises counters on the daily rows that must exist (the void columns).
     *
     * @param  array<string, int>  $counters
     */
    public function raiseDaily(SalesDelta $delta, array $counters): void
    {
        foreach ($delta->daily as $row) {
            self::shift('rpt_sales_daily', array_intersect_key($row, array_flip(SalesDelta::DAILY_KEY)), $counters, '+');
        }
    }

    /**
     * UPDATE table SET c = c ± ? … WHERE key = ? …; column names come from SalesDelta's constants, never from input.
     *
     * @param  array<string, int|string|null>  $key
     * @param  array<string, int|string|null>  $counters
     * @param  '+'|'-'  $sign
     */
    private static function shift(string $table, array $key, array $counters, string $sign): int
    {
        $set = implode(', ', array_map(fn (string $c) => "`{$c}` = `{$c}` {$sign} ?", array_keys($counters)));
        $where = implode(' AND ', array_map(fn (string $c) => "`{$c}` = ?", array_keys($key)));

        return DB::update("UPDATE `{$table}` SET {$set} WHERE {$where}", [...array_values($counters), ...array_values($key)]);
    }
}
