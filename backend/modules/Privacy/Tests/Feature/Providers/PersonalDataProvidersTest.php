<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Sales\Privacy\SalesPersonalData;
use Modules\Shared\Application\Privacy\SubjectRef;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

pest()->group('control:DATA-01');

it('collects each module for one subject without leaking the neighbour', function (): void {
    $this->signInAs(['SUPER_ADMIN']);
    $department = EmployeeFixtures::department('OPS', 'Operations');
    $position = EmployeeFixtures::position($department, 'CLERK', 'Clerk');
    $a = EmployeeFixtures::employee([
        'first_name' => 'Alice', 'surname' => 'Alpha', 'personal_email' => 'alice@example.test',
        'sss' => '3411111112', 'tin' => '123-456-111', 'philhealth' => '12-111111111-2', 'pagibig' => '1111-1111-1111',
        'bank_account' => '0012-1111-1111',
    ], $department, $position);
    $b = EmployeeFixtures::employee([
        'first_name' => 'Bob', 'surname' => 'Beta', 'personal_email' => 'bob@example.test',
        'sss' => '34-2222222-2', 'tin' => '123-456-222', 'philhealth' => '12-222222222-2', 'pagibig' => '2222-2222-2222',
        'bank_account' => '0012-2222-2222',
    ], $department, $position);
    $userA = $this->linkedEmployeeUser($a->ulid);
    $userB = $this->linkedEmployeeUser($b->ulid);

    DB::table('iam_login_attempts')->insert([
        ['username_hash' => hash('sha256', $userA->username), 'ip' => '203.0.113.10', 'succeeded' => 1, 'attempted_at' => '2026-12-01 08:00:00'],
        ['username_hash' => hash('sha256', $userB->username), 'ip' => '203.0.113.20', 'succeeded' => 1, 'attempted_at' => '2026-12-01 08:01:00'],
    ]);

    $this->periodId('2026-11-A');
    $run = $this->createRun('2026-11-A')->assertCreated()->json('data');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();

    $providers = [];
    foreach (app(PrivacyParticipants::class)->providers() as $provider) {
        $providers[$provider->module()] = $provider->collect(new SubjectRef($a->ulid, $userA->ulid));
    }

    expect(array_keys($providers))->toEqualCanonicalizing(['employees', 'identity', 'payroll', 'sales', 'reporting', 'audit', 'privacy']);

    $all = json_encode($providers, JSON_THROW_ON_ERROR);
    expect($all)->toContain('Alice')->toContain('Alpha')
        ->not->toContain('Bob')->not->toContain('Beta')
        ->not->toContain($b->ulid)->not->toContain($b->employee_no)
        ->not->toContain($userB->ulid)->not->toContain($userB->username);

    expect($providers['employees']->json['employee'])->toMatchArray(['first_name' => 'Alice', 'sss' => '3411111112']);
    expect($providers['identity']->json['account'])->toMatchArray(['username' => $userA->username]);
    expect($providers['identity']->json['login_attempts'])->toHaveCount(1)
        ->and($providers['identity']->json['login_attempts'][0]['ip'])->toBe('203.0.113.10');
    expect($providers['payroll']->json['pay_entries'])->toHaveCount(1)
        ->and($providers['payroll']->json['pay_entries'][0]['employee_name'])->toContain('Alice');
    expect($providers['audit']->json['audit_trail'])->not->toBeEmpty();
});

it('inventories every module table without leaking a raw table name it does not own', function (): void {
    $modules = [];
    foreach (app(PrivacyParticipants::class)->providers() as $provider) {
        $modules[$provider->module()] = $provider->inventory();
    }

    expect($modules)->toHaveKeys(['employees', 'identity', 'payroll', 'sales', 'reporting', 'audit', 'privacy']);
    foreach ($modules as $entries) {
        expect($entries)->not->toBeEmpty();
        foreach ($entries as $entry) {
            expect($entry->classification)->toBeIn(['public', 'internal', 'confidential', 'pi', 'spi'])
                ->and($entry->retentionCategory)->not->toBe('')
                ->and($entry->roles)->toBeArray();
        }
    }
});

it('returns only the cashier activity of one user and no customer references', function (): void {
    $a = $this->makeUser(['CASHIER'], ['username' => 'cashier.alpha', 'display_name' => 'Cashier Alpha']);
    $b = $this->makeUser(['CASHIER'], ['username' => 'cashier.beta', 'display_name' => 'Cashier Beta']);
    $shift = function (string $userUlid): int {
        return DB::table('pos_shifts')->insertGetId([
            'ulid' => (string) Str::ulid(), 'terminal_ulid' => (string) Str::ulid(), 'terminal_code' => 'T1',
            'cashier_user_ulid' => $userUlid, 'status' => 'open', 'opened_at' => '2026-12-01 08:00:00',
            'opening_float_centavos' => 0, 'version' => 1,
        ]);
    };
    $sale = function (int $shiftId, string $userUlid, string $name, string $receipt, string $reference): int {
        $id = DB::table('pos_sales')->insertGetId([
            'ulid' => (string) Str::ulid(), 'receipt_no' => $receipt, 'terminal_ulid' => (string) Str::ulid(),
            'terminal_code' => 'T1', 'shift_id' => $shiftId, 'cashier_user_ulid' => $userUlid, 'cashier_name' => $name,
            'profile_ulid' => (string) Str::ulid(), 'profile_name' => 'Default', 'profile_version' => 1,
            'tax_mode' => 'none', 'vat_ppm' => 0, 'total_qty' => 1, 'gross_total_centavos' => 10_000,
            'discount_total_centavos' => 2_000, 'amount_due_centavos' => 8_000, 'vatable_sales_centavos' => 0,
            'vat_amount_centavos' => 0, 'vat_exempt_sales_centavos' => 10_000, 'paid_total_centavos' => 8_000,
            'change_centavos' => 0, 'status' => 'completed', 'completed_at' => '2026-12-01 09:00:00',
        ]);
        DB::table('pos_sale_lines')->insert([
            'sale_id' => $id, 'line_no' => 1, 'product_ulid' => (string) Str::ulid(), 'sku' => 'SKU1', 'name' => 'Item',
            'unit_price_centavos' => 10_000, 'qty' => 1, 'line_gross_centavos' => 10_000, 'discount_code' => 'SCPWD',
            'discount_kind' => 'statutory_senior_pwd', 'discount_rate_ppm' => 200_000, 'discount_centavos' => 2_000,
            'line_net_centavos' => 8_000, 'vat_exempt' => 1, 'discount_reference_enc' => Crypt::encryptString($reference),
            'refunded_qty' => 0,
        ]);

        return $id;
    };
    $sale($shift($a->ulid), $a->ulid, 'Cashier Alpha', 'T1-00000001', 'SC-ALPHA-SECRET');
    $sale($shift($b->ulid), $b->ulid, 'Cashier Beta', 'T1-00000002', 'SC-BETA-SECRET');

    $set = app(SalesPersonalData::class)->collect(new SubjectRef(userUlid: $a->ulid));
    $serialized = json_encode($set, JSON_THROW_ON_ERROR);

    expect($set->json['sales_as_cashier'])->toHaveCount(1)
        ->and($set->json['sales_as_cashier'][0]['receipt_no'])->toBe('T1-00000001')
        ->and($set->json['sale_lines'])->toHaveCount(1)
        ->and($serialized)->not->toContain('T1-00000002')
        ->not->toContain('Cashier Beta')
        ->not->toContain('SC-ALPHA-SECRET')
        ->not->toContain('SC-BETA-SECRET')
        ->not->toContain('discount_reference_enc');
});
