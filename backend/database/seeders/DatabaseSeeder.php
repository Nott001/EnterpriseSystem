<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference-data seeders (idempotent, run on every deploy) are added by later specs (01b §9.6).
 * Spec 04 has no reference data.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void {}
}
