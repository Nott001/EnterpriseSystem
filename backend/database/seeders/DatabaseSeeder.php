<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Modules\Catalog\Database\Seeders\DiscountTypeSeeder;
use Modules\Identity\Database\Seeders\IdentitySeeder;

/**
 * Reference-data seeders (idempotent, run on every deploy; 01b §9.6), then demo data in local and staging only
 * (01b §9.7).
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(IdentitySeeder::class);
        $this->call(DiscountTypeSeeder::class);
        if (app()->environment(['local', 'staging'])) {
            $this->call(CatalogDemoSeeder::class);
        }
    }
}
