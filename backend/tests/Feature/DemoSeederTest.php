<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Database\Seeders\CatalogDemoExtrasSeeder;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Modules\Employees\Database\Seeders\EmployeesDemoSeeder;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Database\Seeders\IdentityDemoSeeder;
use Modules\Payroll\Database\Seeders\PayrollDemoSeeder;
use Modules\Sales\Database\Seeders\SalesDemoSeeder;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Modules\Shared\Infrastructure\Demo\DemoPictures;

// ADR 038: the staging demo dataset, smaller than on the preview.
function seedDemo(): void
{
    app(IdentityDemoSeeder::class)->run();
    app(CatalogDemoSeeder::class)->run();
    app(CatalogDemoExtrasSeeder::class)->run();
    $employees = app(EmployeesDemoSeeder::class);
    $employees->count = 6;
    $employees->run();
    $sales = app(SalesDemoSeeder::class);
    $sales->days = 2;
    $sales->minSales = 2;
    $sales->maxSales = 3;
    $sales->run();
    $payroll = app(PayrollDemoSeeder::class);
    $payroll->periods = ['2026-10-A', '2026-10-B'];
    $payroll->run();
}

it('loads demo accounts, pictures, staff, a POS month and released pay runs through the services, once', function (): void {
    Storage::fake('s3');

    seedDemo();
    seedDemo(); // each part runs once

    expect(DB::table('iam_users')->where('username', 'like', 'demo.%')->count())->toBe(8)
        ->and(DB::table('iam_users')->where('username', 'like', 'demo.%')->where('must_change_password', false)->count())->toBe(0)
        ->and(DB::table('cat_products')->whereNull('image_key')->count())->toBe(0)
        ->and(DB::table('cat_terminal_users')->count())->toBe(5)
        ->and(DB::table('hr_employees')->count())->toBe(6)
        ->and(DB::table('hr_employees')->whereNull('photo_key')->count())->toBe(0);

    // Two days on two terminals, each shift closed with no variance over the threshold.
    $shifts = DB::table('pos_shifts')->get(['status', 'variance_centavos', 'opened_at']);
    expect($shifts)->toHaveCount(4)
        ->and($shifts->pluck('status')->unique()->all())->toBe(['closed'])
        ->and($shifts->every(fn ($s) => abs((int) $s->variance_centavos) < 25))->toBeTrue();
    $sales = DB::table('pos_sales')->get(['status', 'completed_at']);
    expect($sales->count())->toBeGreaterThanOrEqual(8)->toBeLessThanOrEqual(12)
        ->and($sales->pluck('status')->unique()->all())->toBe(['completed'])
        // Dated on the demo days, not today.
        ->and($sales->every(fn ($s) => new DateTimeImmutable((string) $s->completed_at) < new DateTimeImmutable('today')))->toBeTrue();

    $runs = DB::table('pay_runs')->get(['status', 'submitted_by', 'approved_by']);
    expect($runs)->toHaveCount(2)
        ->and($runs->pluck('status')->unique()->all())->toBe(['released'])
        ->and($runs->every(fn ($r) => $r->submitted_by !== $r->approved_by))->toBeTrue();

    // The seeding leaves no one signed in and the real clock in place.
    expect(Auth::guard('web')->user())->toBeNull()
        ->and(app(Clock::class))->not->toBeInstanceOf(FrozenClock::class);
});

it('refuses to load demo data or act as a demo account in production', function (string $seeder): void {
    app()->instance('env', 'production');
    try {
        expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class);
        expect(fn () => app(DemoActor::class)->actAs('demo.hr'))->toThrow(RuntimeException::class);
    } finally {
        app()->instance('env', 'testing');
    }
})->with([IdentityDemoSeeder::class, CatalogDemoExtrasSeeder::class, EmployeesDemoSeeder::class, SalesDemoSeeder::class, PayrollDemoSeeder::class]);

it('draws pictures that are valid images and the same for the same name', function (): void {
    foreach ([DemoPictures::avatar('Maria Dela Cruz'), DemoPictures::product('PZ-MARG', 'Margherita pizza'), DemoPictures::product('DRK-COLA', 'Cola'), DemoPictures::product('BK-F001', 'The Lantern Keeper')] as $png) {
        expect(getimagesizefromstring($png))->toMatchArray([0 => 480, 1 => 480, 'mime' => 'image/png']);
    }
    expect(DemoPictures::avatar('Ana Villanueva'))->toBe(DemoPictures::avatar('Ana Villanueva'))
        ->not->toBe(DemoPictures::avatar('Mark Aquino'));
});
