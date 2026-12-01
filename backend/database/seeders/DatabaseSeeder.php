<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Database\Seeders\DiscountTypeSeeder;
use Modules\Identity\Database\Seeders\IdentitySeeder;

/**
 * Reference-data seeders (idempotent, run on every deploy) are added by later specs (01b §9.6).
 * Spec 04 has no reference data.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(IdentitySeeder::class);
        $this->call(DiscountTypeSeeder::class);
    }
}
