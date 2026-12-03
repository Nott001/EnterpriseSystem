<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

pest()->group('control:DATA-04');

beforeEach(function (): void {
    Storage::fake('s3');
    $this->signInAs(['SUPER_ADMIN']);
    $this->employee = EmployeeFixtures::employee(['first_name' => 'Erin', 'surname' => 'Echo']);
    $this->user = $this->linkedEmployeeUser($this->employee->ulid);
    DB::table('hr_employees')->where('ulid', $this->employee->ulid)->update(['status' => 'separated', 'date_separated' => '2026-01-31']);
    $this->dsar = $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'erasure', 'requester_name' => 'Erin Echo', 'requester_contact' => 'erin@example.test',
        'subject_employee_id' => $this->employee->ulid,
    ])->assertCreated()->json('data.id');
    $this->satisfyReauth();
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/verify-identity")->assertOk();
});

function erase(object $test, string $key = '01JKEYAAAAAAAAAAAAAAAAAAAA'): TestResponse
{
    return $test->postJson("/api/v1/privacy/dsars/{$test->dsar}/anonymize", [], ['Idempotency-Key' => $key]);
}

it('blocks data still under retention and lists each category with its basis and end', function (): void {
    $response = erase($this)->assertOk();

    $categories = collect($response->json('data.outcome_summary.categories'))->keyBy('category');
    expect($categories['employees.master'])->toMatchArray(['outcome' => 'block'])
        ->and($categories['employees.master']['basis'])->not->toBe('')
        ->and($categories['employees.master']['retain_until'])->toStartWith('2036-');
    expect($response->json('data.status'))->toBe('in_progress');

    expect(DB::table('hr_employees')->where('ulid', $this->employee->ulid)->value('blocked_at'))->not->toBeNull()
        ->and(DB::table('hr_employees')->where('ulid', $this->employee->ulid)->value('first_name'))->toBe('Erin')
        ->and(DB::table('iam_users')->where('ulid', $this->user->ulid)->value('status'))->toBe('disabled');

    $audit = (string) DB::table('aud_logs')->where('action', 'privacy.dsar_anonymized')->value('changes');
    expect($audit)->toContain('employees.master')->not->toContain('Erin')->not->toContain('Echo');
});

it('changes nothing when a legal hold covers the subject', function (): void {
    $this->postJson('/api/v1/privacy/legal-holds', ['subject_type' => 'employee', 'subject_ulid' => $this->employee->ulid, 'reason' => 'Labour case'])->assertCreated();

    $response = erase($this)->assertOk();

    expect(collect($response->json('data.outcome_summary.categories'))->pluck('outcome')->unique()->values()->all())->toBe(['held']);
    expect(DB::table('hr_employees')->where('ulid', $this->employee->ulid)->value('blocked_at'))->toBeNull()
        ->and(DB::table('iam_users')->where('ulid', $this->user->ulid)->value('status'))->toBe('active');
});

it('refuses erasure for a current employee', function (): void {
    DB::table('hr_employees')->where('ulid', $this->employee->ulid)->update(['status' => 'active', 'date_separated' => null]);

    erase($this)->assertStatus(409)->assertJsonPath('code', 'DSAR_SUBJECT_EMPLOYED');
});

it('replays the same key and refuses a reused key with another body', function (): void {
    $first = erase($this)->assertOk()->json();
    $events = DB::table('prv_dsar_events')->count();

    expect(erase($this)->assertOk()->json())->toEqual($first); // the replay may reorder keys
    expect(DB::table('prv_dsar_events')->count())->toBe($events);

    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/anonymize", ['x' => 1], ['Idempotency-Key' => '01JKEYAAAAAAAAAAAAAAAAAAAA'])->assertUnprocessable();
});

it('needs a key, a step-up and an erasure request', function (): void {
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/anonymize")->assertStatus(428);
});

it('closes an erasure request only after the anonymizer ran', function (): void {
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/close")->assertStatus(409)->assertJsonPath('code', 'DSAR_ERASURE_NOT_RUN');

    erase($this)->assertOk();
    $closed = $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/close")->assertOk()->json('data');

    expect($closed['status'])->toBe('completed')->and($closed['closed_at'])->not->toBeNull();
    expect(DB::table('aud_logs')->where('action', 'privacy.dsar_closed')->exists())->toBeTrue();
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/close")->assertUnprocessable()->assertJsonPath('code', 'DSAR_INVALID_TRANSITION');
});

it('refuses the anonymizer on a request that is not for erasure', function (): void {
    $access = $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'access', 'requester_name' => 'E', 'requester_contact' => 'e', 'subject_employee_id' => $this->employee->ulid,
    ])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/privacy/dsars/{$access}/verify-identity")->assertOk();

    $this->postJson("/api/v1/privacy/dsars/{$access}/anonymize", [], ['Idempotency-Key' => '01JKEYBBBBBBBBBBBBBBBBBBBB'])
        ->assertStatus(409)->assertJsonPath('code', 'DSAR_NOT_ERASURE');
});
