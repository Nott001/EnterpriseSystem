<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Database\Seeders\CatalogDemoExtrasSeeder;
use Modules\Catalog\Database\Seeders\CatalogDemoMoreSeeder;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Modules\Employees\Database\Seeders\EmployeesDemoSeeder;
use Modules\Identity\Database\Seeders\IdentityDemoLinksSeeder;
use Modules\Identity\Database\Seeders\IdentityDemoSeeder;
use Modules\Payroll\Database\Seeders\PayrollDemoSeeder;
use Modules\Privacy\Database\Seeders\PrivacyDemoSeeder;
use Modules\Reporting\Database\Seeders\ReportingDemoSeeder;
use Modules\Sales\Database\Seeders\SalesDemoSeeder;
use Modules\Settings\Database\Seeders\PrivacyNoticeSeeder;
use Modules\Settings\Database\Seeders\SettingsDemoSeeder;

/**
 * The staging demo dataset (ADR 038, 039), on top of the reference data: company details and logo, demo accounts,
 * six catalog profiles on four terminals with product photos, 60 staff with avatars, two months of POS trading with
 * card and e-wallet payments, discounts, voids and refunds, loans and five months of pay runs, Privacy Center records
 * and an access review in progress. Every part runs through the application
 * services and refuses to run outside local, staging and testing. Each part runs once, so the command can be
 * repeated. Run it as the application: `php artisan db:seed --class=DemoSeeder --force`.
 */
final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            SettingsDemoSeeder::class,
            IdentityDemoSeeder::class,
            PrivacyNoticeSeeder::class,
            // Employees before the terminals: POS accounts must be linked to an employee (ADR 040 item 3).
            EmployeesDemoSeeder::class,
            IdentityDemoLinksSeeder::class,
            CatalogDemoSeeder::class,
            CatalogDemoMoreSeeder::class,
            CatalogDemoExtrasSeeder::class,
            SalesDemoSeeder::class,
            PayrollDemoSeeder::class,
            PrivacyDemoSeeder::class,
            ReportingDemoSeeder::class,
        ]);
    }
}
