<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

/**
 * Row increments for the four sales projections (01b §6.7). Each list holds rows keyed by the table's primary key,
 * with snapshot columns (written on insert only) and counters (always non-negative; a void subtracts them).
 */
final class SalesDelta
{
    public const DAILY_KEY = ['date', 'terminal_ulid', 'profile_ulid', 'cashier_user_ulid'];

    public const DAILY_SNAPSHOT = ['terminal_code', 'profile_name', 'cashier_name'];

    public const PRODUCT_KEY = ['date', 'terminal_ulid', 'profile_ulid', 'product_ulid'];

    public const PRODUCT_SNAPSHOT = ['sku', 'name', 'page_name'];

    public const DISCOUNT_KEY = ['date', 'terminal_ulid', 'discount_code'];

    public const PAYMENT_KEY = ['date', 'terminal_ulid', 'method'];

    /** @var array<string, array<string, int|string|null>> */
    public array $daily = [];

    /** @var array<string, array<string, int|string|null>> */
    public array $product = [];

    /** @var array<string, array<string, int|string|null>> */
    public array $discount = [];

    /** @var array<string, array<string, int|string|null>> */
    public array $payment = [];

    /**
     * @param  'daily'|'product'|'discount'|'payment'  $table
     * @param  array<string, int|string|null>  $key  Primary key columns and snapshot columns.
     * @param  array<string, int>  $counters
     */
    public function add(string $table, array $key, array $counters): void
    {
        $id = implode('|', array_map(fn ($v) => (string) $v, array_intersect_key($key, array_flip(self::keyOf($table)))));
        $row = $this->{$table}[$id] ?? $key;
        foreach ($counters as $column => $amount) {
            $row[$column] = (int) ($row[$column] ?? 0) + $amount;
        }
        $this->{$table}[$id] = $row;
    }

    /** @return list<string> */
    public static function keyOf(string $table): array
    {
        return match ($table) {
            'daily' => self::DAILY_KEY,
            'product' => self::PRODUCT_KEY,
            'discount' => self::DISCOUNT_KEY,
            default => self::PAYMENT_KEY,
        };
    }

    /** @return list<string> */
    public static function snapshotOf(string $table): array
    {
        return match ($table) {
            'daily' => self::DAILY_SNAPSHOT,
            'product' => self::PRODUCT_SNAPSHOT,
            default => [],
        };
    }
}
