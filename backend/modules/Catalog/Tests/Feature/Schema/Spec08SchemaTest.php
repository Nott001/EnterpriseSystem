<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\TestDatabase;

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE|COLLATION" */
function spec08Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n.'|'.($r->k ?? '')])->all();
}

/** @return list<string> */
function spec08Indexes(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT INDEX_NAME AS i, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MIN(NON_UNIQUE) AS nu FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME ORDER BY INDEX_NAME',
        [TestDatabase::name(), $table],
    ))->map(fn ($r) => ((int) $r->nu === 0 ? 'unique ' : '').$r->i.'('.$r->c.')')->all();
}

const SPEC08_NOW = '2026-12-01 00:00:00';

/** @param array<string, mixed> $overrides */
function spec08Product(array $overrides = []): int
{
    static $n = 0;
    $n++;

    return (int) DB::table('cat_products')->insertGetId(array_merge([
        'ulid' => str_pad('P'.$n, 26, '0'), 'type' => 'item', 'sku' => 'SKU-'.$n, 'name' => 'Item '.$n,
        'base_price_centavos' => 9130, 'created_at' => SPEC08_NOW, 'updated_at' => SPEC08_NOW,
    ], $overrides));
}

function spec08Profile(): int
{
    return (int) DB::table('cat_profiles')->insertGetId([
        'ulid' => str_pad('PR', 26, '0'), 'slug' => 'food', 'name' => 'Food', 'theme_color' => '#1F4E79', 'tax_mode' => 'none',
        'payment_methods' => '["CASH"]', 'attribute_schema' => '[]', 'status' => 'active',
        'created_at' => SPEC08_NOW, 'updated_at' => SPEC08_NOW,
    ]);
}

function spec08Terminal(): int
{
    return (int) DB::table('cat_terminals')->insertGetId([
        'ulid' => str_pad('T', 26, '0'), 'code' => 'T01', 'name' => 'Front', 'created_at' => SPEC08_NOW, 'updated_at' => SPEC08_NOW,
    ]);
}

it('creates cat_products as in 01b §6.4', function (): void {
    expect(spec08Columns('cat_products'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'type' => 'varchar(32)|NO|ascii_bin',
        'sku' => 'varchar(40)|NO|ascii_bin',
        'barcode' => 'varchar(64)|YES|ascii_bin',
        'name' => 'varchar(150)|NO|utf8mb4_0900_ai_ci',
        'description' => 'varchar(500)|YES|utf8mb4_0900_ai_ci',
        'image_key' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
        'base_price_centavos' => 'bigint|NO|',
        'bundle_discount_ppm' => 'int unsigned|YES|',
        'discount_eligible' => 'tinyint(1)|NO|',
        'active' => 'tinyint(1)|NO|',
        'version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec08Indexes('cat_products'))->toBe([
        'idx_cat_products_active_type(active,type)',
        'idx_cat_products_name(name)',
        'unique PRIMARY(id)',
        'unique uq_cat_products_barcode(barcode)',
        'unique uq_cat_products_sku(sku)',
        'unique uq_cat_products_ulid(ulid)',
    ]);
});

it('creates the modifier, component and discount type tables as in 01b §6.4', function (): void {
    expect(spec08Columns('cat_bundle_components'))->toBe([
        'bundle_id' => 'bigint unsigned|NO|',
        'product_id' => 'bigint unsigned|NO|',
        'qty' => 'int unsigned|NO|',
    ])->and(spec08Columns('cat_modifier_groups'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'product_id' => 'bigint unsigned|NO|',
        'name' => 'varchar(64)|NO|utf8mb4_0900_ai_ci',
        'min_select' => 'smallint unsigned|NO|',
        'max_select' => 'smallint unsigned|NO|',
        'sort' => 'smallint unsigned|NO|',
    ])->and(spec08Columns('cat_modifier_options'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'group_id' => 'bigint unsigned|NO|',
        'name' => 'varchar(64)|NO|utf8mb4_0900_ai_ci',
        'price_delta_centavos' => 'bigint|NO|',
        'sort' => 'smallint unsigned|NO|',
        'active' => 'tinyint(1)|NO|',
    ])->and(spec08Columns('cat_discount_types'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'code' => 'varchar(32)|NO|ascii_bin',
        'name' => 'varchar(64)|NO|utf8mb4_0900_ai_ci',
        'kind' => 'varchar(32)|NO|ascii_bin',
        'rate_ppm' => 'int unsigned|NO|',
        'requires_reference' => 'tinyint(1)|NO|',
        'active' => 'tinyint(1)|NO|',
        'version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec08Indexes('cat_bundle_components'))->toBe([
        'idx_cat_bundle_components_product_id(product_id)',
        'unique PRIMARY(bundle_id,product_id)',
    ])->and(spec08Indexes('cat_modifier_groups'))->toContain('idx_cat_modifier_groups_product_id_sort(product_id,sort)')
        ->and(spec08Indexes('cat_modifier_options'))->toContain('idx_cat_modifier_options_group_id_sort(group_id,sort)');
});

it('creates the profile, page and version tables as in 01b §6.4', function (): void {
    expect(spec08Columns('cat_profiles'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'slug' => 'varchar(64)|NO|ascii_bin',
        'name' => 'varchar(100)|NO|utf8mb4_0900_ai_ci',
        'theme_color' => 'varchar(7)|NO|ascii_bin',
        'logo_key' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
        'tax_mode' => 'varchar(32)|NO|ascii_bin',
        'vat_ppm' => 'int unsigned|NO|',
        'payment_methods' => 'json|NO|',
        'receipt_header' => 'varchar(500)|YES|utf8mb4_0900_ai_ci',
        'receipt_footer' => 'varchar(500)|YES|utf8mb4_0900_ai_ci',
        'attribute_schema' => 'json|NO|',
        'status' => 'varchar(32)|NO|ascii_bin',
        'published_version' => 'int unsigned|YES|',
        'version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec08Columns('cat_profile_discount_types'))->toBe([
        'profile_id' => 'bigint unsigned|NO|',
        'discount_type_id' => 'bigint unsigned|NO|',
    ])->and(spec08Columns('cat_pages'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'profile_id' => 'bigint unsigned|NO|',
        'name' => 'varchar(64)|NO|utf8mb4_0900_ai_ci',
        'icon' => 'varchar(32)|YES|ascii_bin',
        'sort' => 'smallint unsigned|NO|',
        'layout' => 'json|NO|',
        'version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec08Columns('cat_page_items'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'page_id' => 'bigint unsigned|NO|',
        'product_id' => 'bigint unsigned|NO|',
        'position' => 'smallint unsigned|NO|',
        'price_override_centavos' => 'bigint|YES|',
        'tile_color' => 'varchar(7)|YES|ascii_bin',
        'attributes' => 'json|YES|',
    ])->and(spec08Columns('cat_profile_versions'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'profile_id' => 'bigint unsigned|NO|',
        'version' => 'int unsigned|NO|',
        'snapshot' => 'json|NO|',
        'snapshot_hash' => 'char(64)|NO|ascii_bin',
        'published_by' => 'char(26)|NO|ascii_bin',
        'published_at' => 'datetime(6)|NO|',
        'note' => 'varchar(255)|YES|utf8mb4_0900_ai_ci',
    ])->and(spec08Indexes('cat_page_items'))->toBe([
        'idx_cat_page_items_product_id(product_id)',
        'unique PRIMARY(id)',
        'unique uq_cat_page_items_page_id_position(page_id,position)',
    ])->and(spec08Indexes('cat_profile_versions'))->toContain('unique uq_cat_profile_versions_profile_id_version(profile_id,version)');
});

it('creates the terminal tables as in 01b §6.4', function (): void {
    expect(spec08Columns('cat_terminals'))->toBe([
        'id' => 'bigint unsigned|NO|',
        'ulid' => 'char(26)|NO|ascii_bin',
        'code' => 'varchar(16)|NO|ascii_bin',
        'name' => 'varchar(64)|NO|utf8mb4_0900_ai_ci',
        'location' => 'varchar(100)|YES|utf8mb4_0900_ai_ci',
        'active' => 'tinyint(1)|NO|',
        'version' => 'int unsigned|NO|',
        'created_at' => 'datetime(6)|NO|',
        'updated_at' => 'datetime(6)|NO|',
    ])->and(spec08Columns('cat_terminal_profiles'))->toBe([
        'terminal_id' => 'bigint unsigned|NO|',
        'profile_id' => 'bigint unsigned|NO|',
        'is_default' => 'tinyint(1)|NO|',
        'default_key' => 'bigint unsigned|YES|',
    ])->and(spec08Columns('cat_terminal_users'))->toBe([
        'terminal_id' => 'bigint unsigned|NO|',
        'user_ulid' => 'char(26)|NO|ascii_bin',
    ])->and(spec08Indexes('cat_terminal_users'))->toBe([
        'idx_cat_terminal_users_user_ulid(user_ulid)',
        'unique PRIMARY(terminal_id,user_ulid)',
    ]);
});

it('allows at most one default profile per terminal', function (): void {
    $terminal = spec08Terminal();
    $profile = spec08Profile();
    $second = (int) DB::table('cat_profiles')->insertGetId([
        'ulid' => str_pad('PR2', 26, '0'), 'slug' => 'books', 'name' => 'Books', 'theme_color' => '#1F4E79', 'tax_mode' => 'none',
        'payment_methods' => '["CASH"]', 'attribute_schema' => '[]', 'status' => 'active', 'created_at' => SPEC08_NOW, 'updated_at' => SPEC08_NOW,
    ]);
    DB::table('cat_terminal_profiles')->insert(['terminal_id' => $terminal, 'profile_id' => $profile, 'is_default' => 1]);

    expect(fn () => DB::table('cat_terminal_profiles')->insert(['terminal_id' => $terminal, 'profile_id' => $second, 'is_default' => 1]))
        ->toThrow(QueryException::class);
    DB::table('cat_terminal_profiles')->insert(['terminal_id' => $terminal, 'profile_id' => $second, 'is_default' => 0]);
    expect(DB::table('cat_terminal_profiles')->count())->toBe(2);
});

it('enforces the 01b checks', function (array $row): void {
    expect(fn () => spec08Product($row))->toThrow(QueryException::class);
})->with([
    'unknown type' => [['type' => 'combo']],
    'zero price' => [['base_price_centavos' => 0]],
    'bundle discount on an item' => [['bundle_discount_ppm' => 200000]],
    'rate over a million' => [['type' => 'bundle', 'bundle_discount_ppm' => 1000001]],
]);

it('rejects a bad theme colour and an out-of-range quantity', function (): void {
    expect(fn () => DB::table('cat_profiles')->insert([
        'ulid' => str_pad('X', 26, '0'), 'slug' => 'x', 'name' => 'X', 'theme_color' => 'red', 'tax_mode' => 'none',
        'payment_methods' => '[]', 'attribute_schema' => '[]', 'status' => 'active', 'created_at' => SPEC08_NOW, 'updated_at' => SPEC08_NOW,
    ]))->toThrow(QueryException::class);

    $bundle = spec08Product(['type' => 'bundle', 'bundle_discount_ppm' => 200000]);
    $item = spec08Product();
    expect(fn () => DB::table('cat_bundle_components')->insert(['bundle_id' => $bundle, 'product_id' => $item, 'qty' => 0]))
        ->toThrow(QueryException::class);
});

it('denies app_rw UPDATE and DELETE on cat_profile_versions', function (): void {
    $profile = spec08Profile();
    DB::table('cat_profile_versions')->insert([
        'profile_id' => $profile, 'version' => 1, 'snapshot' => '{}', 'snapshot_hash' => str_repeat('a', 64),
        'published_by' => str_pad('U', 26, '0'), 'published_at' => SPEC08_NOW,
    ]);

    expect(fn () => DB::update('UPDATE cat_profile_versions SET note = ? WHERE profile_id = ?', ['x', $profile]))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142))
        ->and(fn () => DB::delete('DELETE FROM cat_profile_versions WHERE profile_id = ?', [$profile]))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
});
