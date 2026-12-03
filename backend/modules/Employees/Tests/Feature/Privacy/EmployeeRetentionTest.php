<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Privacy\EmployeeBlockRetentionHandler;
use Modules\Employees\Privacy\EmployeeMasterRetentionHandler;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Application\Privacy\HeldSubjects;

pest()->group('control:DATA-05');

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    $employee = EmployeeFixtures::employee();
    DB::table('hr_employees')->where('id', $employee->id)->update([
        'status' => 'separated',
        'date_hired' => '2014-01-01',
        'date_separated' => '2015-01-01',
    ]);
    $this->employee = DB::table('hr_employees')->where('id', $employee->id)->first();
});

it('blocks a separated employee after three years and sets no other field', function (): void {
    $handler = app(EmployeeBlockRetentionHandler::class);

    expect($handler->count(1095, HeldSubjects::none(), $this->now))->toBe(1);
    expect($handler->dispose(1095, HeldSubjects::none(), $this->now, 500)->count)->toBe(1)
        ->and($handler->dispose(1095, HeldSubjects::none(), $this->now, 500)->count)->toBe(0);

    $row = DB::table('hr_employees')->where('id', $this->employee->id)->first();
    expect($row->blocked_at)->not->toBeNull()
        ->and($row->first_name)->toBe($this->employee->first_name)
        ->and($row->status)->toBe('separated');
});

it('skips a held employee', function (): void {
    $held = new HeldSubjects(['employee' => [(string) $this->employee->ulid]]);
    $handler = app(EmployeeBlockRetentionHandler::class);

    expect($handler->count(1095, $held, $this->now))->toBe(0)
        ->and($handler->dispose(1095, $held, $this->now, 500)->count)->toBe(0);
});

it('anonymizes the master record ten years after separation and changes nothing on a second run', function (): void {
    $handler = app(EmployeeMasterRetentionHandler::class);

    expect($handler->dispose(3650, HeldSubjects::none(), $this->now, 500)->count)->toBe(1)
        ->and($handler->dispose(3650, HeldSubjects::none(), $this->now, 500)->count)->toBe(0);

    $row = DB::table('hr_employees')->where('id', $this->employee->id)->first();
    expect($row->status)->toBe('anonymized')
        ->and($row->first_name)->toStartWith('ANONYMIZED-')
        ->and($row->surname)->toBe($row->first_name)
        ->and($row->middle_name)->toBeNull()
        ->and($row->sss_enc)->toBeNull()
        ->and($row->sss_bidx)->toBeNull()
        ->and($row->tin_enc)->toBeNull()
        ->and($row->contact_enc)->toBeNull()
        ->and($row->department_id)->toBe($this->employee->department_id)
        ->and($row->date_hired)->toBe($this->employee->date_hired)
        ->and($row->basic_rate_centavos)->toBe($this->employee->basic_rate_centavos);
});
