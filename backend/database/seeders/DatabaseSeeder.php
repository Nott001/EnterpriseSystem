<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Modules\Catalog\Database\Seeders\DiscountTypeSeeder;
use Modules\Identity\Database\Seeders\IdentitySeeder;
use Modules\Payroll\Database\Seeders\RuleSetSeeder;
use Modules\Privacy\Database\Seeders\RetentionRulesSeeder;
use Modules\Settings\Database\Seeders\PrivacyNoticeSeeder;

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
        $this->call(RuleSetSeeder::class);
        $this->call(RetentionRulesSeeder::class);
        // The standard privacy notice, once a Super Admin exists to publish it (ADR 040 item 7).
        $this->call(PrivacyNoticeSeeder::class);
        if (app()->environment(['local', 'staging'])) {
            $this->call(CatalogDemoSeeder::class);
        }
    }
}
