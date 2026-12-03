<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Catalog\Database\Seeders\CatalogDemoExtrasSeeder;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Modules\Employees\Database\Seeders\EmployeesDemoSeeder;
use Modules\Identity\Database\Seeders\IdentityDemoSeeder;
use Modules\Payroll\Database\Seeders\PayrollDemoSeeder;
use Modules\Sales\Database\Seeders\SalesDemoSeeder;

/**
 * The staging demo dataset (ADR 038), on top of the reference data: demo accounts, the demo catalog with pictures,
 * staff with avatars, a month of POS trading and four released pay runs. Every part runs through the application
 * services and refuses to run outside local, staging and testing. Each part runs once, so the command can be
 * repeated. Run it as the application: `php artisan db:seed --class=DemoSeeder --force`.
 */
final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            IdentityDemoSeeder::class,
            CatalogDemoSeeder::class,
            CatalogDemoExtrasSeeder::class,
            EmployeesDemoSeeder::class,
            SalesDemoSeeder::class,
            PayrollDemoSeeder::class,
        ]);
    }
}
