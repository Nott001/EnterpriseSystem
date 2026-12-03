<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Identity\Privacy\AccountRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;

it('anonymizes a disabled account of a long-separated employee', function (): void {
    $employee = EmployeeFixtures::employee();
    DB::table('hr_employees')->where('id', $employee->id)->update([
        'status' => 'separated', 'date_hired' => '2014-01-01', 'date_separated' => '2015-01-01',
    ]);
    $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    $id = DB::table('iam_users')->insertGetId([
        'ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2Z', 'username' => 'maria.delacruz', 'display_name' => 'Maria Dela Cruz',
        'email_enc' => 'cipher', 'email_bidx' => str_repeat('a', 32), 'password_hash' => 'hash', 'status' => 'disabled',
        'must_change_password' => false, 'employee_ulid' => $employee->ulid,
        'created_at' => '2015-01-01 00:00:00.000000', 'updated_at' => '2015-01-01 00:00:00.000000',
    ]);

    $handler = app(AccountRetentionHandler::class);
    expect($handler->count(1095, HeldSubjects::none(), $now))->toBe(1)
        ->and($handler->dispose(1095, HeldSubjects::none(), $now, 500)->count)->toBe(1)
        ->and($handler->dispose(1095, HeldSubjects::none(), $now, 500)->count)->toBe(0);

    $row = DB::table('iam_users')->where('id', $id)->first();
    expect($row->username)->toStartWith('anon-')
        ->and($row->display_name)->toStartWith('ANONYMIZED-')
        ->and($row->email_enc)->toBeNull()
        ->and($row->email_bidx)->toBeNull();
});

it('skips an account whose employee is under a hold', function (): void {
    $employee = EmployeeFixtures::employee();
    DB::table('hr_employees')->where('id', $employee->id)->update([
        'status' => 'separated', 'date_hired' => '2014-01-01', 'date_separated' => '2015-01-01',
    ]);
    DB::table('iam_users')->insert([
        'ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W30', 'username' => 'held.user', 'display_name' => 'Held User',
        'password_hash' => 'hash', 'status' => 'disabled', 'must_change_password' => false,
        'employee_ulid' => $employee->ulid, 'created_at' => '2015-01-01 00:00:00.000000', 'updated_at' => '2015-01-01 00:00:00.000000',
    ]);
    $held = new HeldSubjects(['employee' => [(string) $employee->ulid]]);

    expect(app(AccountRetentionHandler::class)->count(1095, $held, new DateTimeImmutable('2026-12-01T00:00:00Z')))->toBe(0);
});
