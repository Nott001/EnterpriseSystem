<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-06-30T02:00:00Z')));
    $this->employee = EmployeeFixtures::employee();
    $this->account = $this->makeUser(['EMPLOYEE']);
    DB::table('iam_users')->where('id', $this->account->id)->update(['employee_ulid' => $this->employee->ulid]);
    DB::table('sessions')->insert(['id' => 'emp-session', 'user_id' => $this->account->id, 'payload' => '', 'last_activity' => time()]);
    $this->signInAs(['HR']);
    $this->satisfyReauth();
});

it('separates the employee, disables the linked account and ends its sessions', function (): void {
    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/archive', ['date_separated' => '2026-06-30', 'reason' => 'Resigned'])
        ->assertOk()
        ->assertJsonPath('data.status', 'separated')
        ->assertJsonPath('data.date_separated', '2026-06-30')
        ->assertJsonPath('data.linked_account.active', false);

    expect(DB::table('iam_users')->where('id', $this->account->id)->value('status'))->toBe('disabled')
        ->and(DB::table('sessions')->where('user_id', $this->account->id)->count())->toBe(0)
        ->and(DB::table('aud_logs')->where('action', 'employee.archived')->value('reason'))->toBe('Resigned');
});

it('rolls back the separation and the account disable when the audit write after them fails', function (): void {
    $this->app->instance(AuditLogger::class, new class implements AuditLogger
    {
        public function record(string $action, ?AuditSubject $subject = null, array $before = [], array $after = [], ?string $reason = null, AuditOutcome $outcome = AuditOutcome::Success): string
        {
            if ($action === 'employee.archived') {
                throw new RuntimeException('audit store down');
            }

            return '01KB0AUD000000000000000001';
        }
    });

    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/archive', ['date_separated' => '2026-06-30', 'reason' => 'Resigned'])
        ->assertStatus(500);

    expect(DB::table('iam_users')->where('id', $this->account->id)->value('status'))->toBe('active')
        ->and(DB::table('sessions')->where('user_id', $this->account->id)->count())->toBe(1)
        ->and(DB::table('hr_employees')->where('ulid', $this->employee->ulid)->value('status'))->toBe('active');
});

it('checks the separation date and needs a reason and re-auth', function (): void {
    $url = '/api/v1/employees/'.$this->employee->ulid.'/archive';
    $this->postJson($url, ['date_separated' => '2026-07-01', 'reason' => 'Resigned'])
        ->assertStatus(422)->assertJsonPath('errors.date_separated.0', "The separation date can't be in the future.");
    $this->postJson($url, ['date_separated' => '2025-12-31', 'reason' => 'Resigned'])
        ->assertStatus(422)->assertJsonPath('errors.date_separated.0', "The separation date can't be before the hire date.");
    $this->postJson($url, ['date_separated' => '2026-06-30'])->assertStatus(422)->assertJsonValidationErrors(['reason']);
});

it('needs a recent re-auth to archive', function (): void {
    $this->flushSession();
    $this->signInAs(['HR']);

    $this->postJson('/api/v1/employees/'.$this->employee->ulid.'/archive', ['date_separated' => '2026-06-30', 'reason' => 'Resigned'])
        ->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('answers 409 when archiving twice, and reinstates keeping the number and leaving the account disabled', function (): void {
    $url = '/api/v1/employees/'.$this->employee->ulid;
    $this->postJson($url.'/reinstate', ['reason' => 'Error'])->assertStatus(409)->assertJsonPath('code', 'EMPLOYEE_NOT_SEPARATED');
    $this->postJson($url.'/archive', ['date_separated' => '2026-06-30', 'reason' => 'Resigned'])->assertOk();
    $this->postJson($url.'/archive', ['date_separated' => '2026-06-30', 'reason' => 'Resigned'])
        ->assertStatus(409)->assertJsonPath('code', 'EMPLOYEE_ALREADY_SEPARATED');

    $this->postJson($url.'/reinstate', ['reason' => 'Rehired in error'])
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.date_separated', null)
        ->assertJsonPath('data.employee_no', 'EMP-2026-0001')
        ->assertJsonPath('data.linked_account.active', false);
    expect(DB::table('aud_logs')->where('action', 'employee.reinstated')->value('reason'))->toBe('Rehired in error');
});
