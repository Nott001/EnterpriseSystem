<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Database\Seeders\CatalogDemoExtrasSeeder;
use Modules\Catalog\Database\Seeders\CatalogDemoMoreSeeder;
use Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use Modules\Employees\Database\Seeders\EmployeesDemoSeeder;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Database\Seeders\IdentityDemoLinksSeeder;
use Modules\Identity\Database\Seeders\IdentityDemoSeeder;
use Modules\Payroll\Database\Seeders\PayrollDemoSeeder;
use Modules\Privacy\Database\Seeders\PrivacyDemoSeeder;
use Modules\Reporting\Database\Seeders\ReportingDemoSeeder;
use Modules\Sales\Database\Seeders\SalesDemoSeeder;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Settings\Database\Seeders\PrivacyNoticeSeeder;
use Modules\Settings\Database\Seeders\SettingsDemoSeeder;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Modules\Shared\Infrastructure\Demo\DemoPictures;

// ADR 038, 039: the staging demo dataset, smaller than on the preview.
function seedDemo(): void
{
    app(SettingsDemoSeeder::class)->run();
    app(IdentityDemoSeeder::class)->run();
    app(PrivacyNoticeSeeder::class)->run();
    $employees = app(EmployeesDemoSeeder::class);
    $employees->count = 8;
    $employees->run();
    app(IdentityDemoLinksSeeder::class)->run();
    app(CatalogDemoSeeder::class)->run();
    app(CatalogDemoMoreSeeder::class)->run();
    app(CatalogDemoExtrasSeeder::class)->run();
    $sales = app(SalesDemoSeeder::class);
    $sales->days = 2;
    $sales->minSales = 2;
    $sales->maxSales = 3;
    $sales->exceptionsEvery = 2;
    $sales->run();
    $payroll = app(PayrollDemoSeeder::class);
    $payroll->periods = ['2026-10-A'];
    $payroll->pending = '2026-10-B';
    $payroll->loans = 2;
    $payroll->run();
    app(PrivacyDemoSeeder::class)->run();
    app(ReportingDemoSeeder::class)->run();
}

it('loads the demo dataset through the services, once', function (): void {
    Storage::fake('s3');

    seedDemo();
    seedDemo(); // each part runs once

    expect(DB::table('iam_users')->where('username', 'like', 'demo.%')->count())->toBe(15)
        ->and(DB::table('iam_users')->where('username', 'like', 'demo.%')->where('must_change_password', false)->count())->toBe(0)
        ->and(DB::table('cat_profiles')->count())->toBe(6)
        ->and(DB::table('cat_terminals')->count())->toBe(4)
        ->and(DB::table('cat_products')->whereNull('image_key')->count())->toBe(0)
        ->and(DB::table('cat_terminal_users')->count())->toBe(9)
        ->and(DB::table('hr_employees')->count())->toBe(8)
        // Every POS account is linked to an employee (ADR 040 item 3).
        ->and(DB::table('iam_users')->whereIn('username', IdentityDemoLinksSeeder::POS_ACCOUNTS)->whereNull('employee_ulid')->count())->toBe(0)
        ->and(DB::table('hr_employees')->whereNull('photo_key')->count())->toBe(0)
        ->and(app(SettingsReader::class)->get('company', 'trade_name'))->toBe('OmniMart Food Hall (demo)')
        ->and(app(SettingsReader::class)->get('company', 'logo_key'))->not->toBe('');

    // Every active product is on a terminal's layout, with its picture showing (pictures are added after publishing).
    $onTills = [];
    foreach (DB::table('cat_terminals')->pluck('ulid') as $terminal) {
        foreach (app(CatalogReader::class)->layoutForTerminal((string) $terminal)->profiles ?? [] as $profile) {
            foreach ($profile['snapshot']['pages'] as $page) {
                foreach ($page['items'] as $item) {
                    $onTills[$item['product_id']] = ($onTills[$item['product_id']] ?? false) || $item['has_image'];
                }
            }
        }
    }
    $active = DB::table('cat_products')->where('active', true)->pluck('ulid')->map(strval(...))->sort()->values()->all();
    expect(collect($onTills)->keys()->sort()->values()->all())->toBe($active)
        ->and(array_unique(array_values($onTills)))->toBe([true]);

    // Two days on four terminals, each shift closed with no variance over the threshold.
    $shifts = DB::table('pos_shifts')->get(['status', 'variance_centavos']);
    expect($shifts)->toHaveCount(8)
        ->and($shifts->pluck('status')->unique()->all())->toBe(['closed'])
        ->and($shifts->every(fn ($s) => abs((int) $s->variance_centavos) < 25))->toBeTrue();
    $sales = DB::table('pos_sales')->get(['status', 'completed_at']);
    expect($sales->count())->toBeGreaterThanOrEqual(16)
        ->and($sales->pluck('status')->unique()->sort()->values()->all())->toContain('completed', 'voided')
        ->and(DB::table('pos_refunds')->count())->toBeGreaterThan(0)
        ->and(DB::table('pos_cash_movements')->where('type', 'paid_out')->count())->toBeGreaterThan(0)
        // Dated on the demo days, not today.
        ->and($sales->every(fn ($s) => new DateTimeImmutable((string) $s->completed_at) < new DateTimeImmutable('today')))->toBeTrue();

    $runs = DB::table('pay_runs')->orderBy('id')->get(['status', 'submitted_by', 'approved_by']);
    expect($runs->pluck('status')->all())->toBe(['released', 'submitted'])
        ->and($runs->every(fn ($r) => $r->submitted_by !== $r->approved_by))->toBeTrue()
        ->and(DB::table('pay_loans')->count())->toBe(2);

    expect(DB::table('prv_dsars')->pluck('status')->unique()->sort()->values()->all())->toBe(['completed', 'denied', 'in_progress', 'received', 'verified'])
        ->and(DB::table('prv_incidents')->count())->toBe(3)
        ->and(DB::table('prv_consents')->count())->toBeGreaterThan(0)
        ->and(DB::table('rpt_access_reviews')->count())->toBe(1)
        // No Super Admin among the demo accounts, so the standard notice waits for a real one (ADR 040 item 7).
        ->and(DB::table('sys_privacy_notices')->count())->toBe(0);

    // The seeding leaves no one signed in and the real clock in place.
    expect(Auth::guard('web')->user())->toBeNull()
        ->and(app(Clock::class))->not->toBeInstanceOf(FrozenClock::class);
});

it('runs again when a terminal already has an account that is not linked to an employee', function (): void {
    Storage::fake('s3');
    seedDemo();
    // An older assignment (before ADR 040 item 3) of an account with no employee.
    $unlinked = DB::table('iam_users')->where('username', 'demo.cashier1')->value('ulid');
    DB::table('iam_users')->where('ulid', $unlinked)->update(['employee_ulid' => null]);
    $t01 = DB::table('cat_terminals')->where('code', 'T01')->value('id');

    app(CatalogDemoExtrasSeeder::class)->run();

    expect(DB::table('cat_terminal_users')->where('terminal_id', $t01)->pluck('user_ulid')->all())->not->toContain($unlinked)
        ->and(DB::table('cat_terminal_users')->where('terminal_id', $t01)->count())->toBe(2);
});

it('refuses to load demo data or act as a demo account in production', function (string $seeder): void {
    app()->instance('env', 'production');
    try {
        expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class);
        expect(fn () => app(DemoActor::class)->actAs('demo.hr'))->toThrow(RuntimeException::class);
    } finally {
        app()->instance('env', 'testing');
    }
})->with([SettingsDemoSeeder::class, IdentityDemoSeeder::class, CatalogDemoMoreSeeder::class, CatalogDemoExtrasSeeder::class, EmployeesDemoSeeder::class,
    SalesDemoSeeder::class, PayrollDemoSeeder::class, PrivacyDemoSeeder::class, ReportingDemoSeeder::class, IdentityDemoLinksSeeder::class]);

it('draws pictures that are valid images and the same for the same name', function (): void {
    foreach ([DemoPictures::avatar('Maria Dela Cruz'), DemoPictures::product('PZ-MARG', 'Margherita pizza'), DemoPictures::product('DRK-COLA', 'Cola'), DemoPictures::product('BK-F001', 'The Lantern Keeper')] as $png) {
        expect(getimagesizefromstring($png))->toMatchArray([0 => 480, 1 => 480, 'mime' => 'image/png']);
    }
    expect(DemoPictures::avatar('Ana Villanueva'))->toBe(DemoPictures::avatar('Ana Villanueva'))
        ->not->toBe(DemoPictures::avatar('Mark Aquino'));
});

it('has a CC0 or public-domain photo for every demo product, listed in the credits', function (): void {
    $credits = (string) file_get_contents(database_path('demo-photos/CREDITS.md'));
    foreach (glob(database_path('demo-photos/*.jpg')) ?: [] as $path) {
        expect(getimagesize($path))->toMatchArray([0 => 512, 1 => 512, 'mime' => 'image/jpeg'])
            ->and($credits)->toContain('`'.basename($path).'`');
    }
    expect(DemoPictures::photo('PZ-MARG'))->not->toBeNull()
        ->and(DemoPictures::photo('NO-SUCH-SKU'))->toBeNull()
        ->and(DemoPictures::photo('../../.env'))->toBeNull()
        ->and(getimagesizefromstring(DemoPictures::logo()))->toMatchArray([0 => 480, 1 => 480, 'mime' => 'image/png']);
});
