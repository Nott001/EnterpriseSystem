<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

// Criterion 1 under concurrency: the year's sequence row is locked FOR UPDATE for the whole registration, so a
// second registration waits for the first and can never read the same last_seq. A second connection plays the
// other registration by holding that lock.

uses(SignsIn::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-03-02T01:00:00Z')));
    // The migrator account plays the other request: app_rw may not DELETE, and the row must be removed afterwards.
    config(['database.connections.other_request' => config('database.connections.migrator')]);
    $other = DB::connection('other_request');
    $other->table('hr_employee_sequences')->where('year', 2026)->delete();
    $other->table('hr_employee_sequences')->insert(['year' => 2026, 'last_seq' => 41]);
    $other->beginTransaction();
    $other->table('hr_employee_sequences')->where('year', 2026)->lockForUpdate()->first();
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
});

afterEach(function (): void {
    $other = DB::connection('other_request');
    $other->rollBack();
    $other->table('hr_employee_sequences')->where('year', 2026)->delete();
    DB::purge('other_request');
});

it('makes a registration wait for the sequence lock and answer 409 when it stays taken', function (): void {
    $department = EmployeeFixtures::department();
    $this->signInAs(['HR']);

    $this->postJson('/api/v1/employees', EmployeeFixtures::body($department, EmployeeFixtures::position($department)), ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(409)->assertJsonPath('code', 'CONCURRENT_UPDATE');
    expect(DB::table('hr_employees')->count())->toBe(0);
});
