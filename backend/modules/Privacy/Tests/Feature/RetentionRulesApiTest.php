<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-05');

beforeEach(function (): void {
    $this->user = $this->signInAs(['SUPER_ADMIN']);
});

it('lists the active retention rules seeded at version 1', function (): void {
    $rules = collect($this->getJson('/api/v1/privacy/retention-rules')->assertOk()->json('data'));

    expect($rules)->toHaveCount(16);
    expect($rules->firstWhere('category', 'payroll.records'))->toMatchArray([
        'category' => 'payroll.records',
        'retain_days' => 3650,
        'action' => 'anonymize',
        'version' => 1,
    ]);
});

it('writes version 2 and deactivates version 1 for a changed category', function (): void {
    $this->satisfyReauth();

    $response = $this->putJson('/api/v1/privacy/retention-rules', [
        'rules' => [['category' => 'employees.master', 'retain_days' => 4000, 'basis_note' => 'Counsel: keep ten years plus review.']],
        'reason' => 'Annual DPO review',
    ])->assertOk();

    $rule = collect($response->json('data'))->firstWhere('category', 'employees.master');
    expect($rule)->toMatchArray(['retain_days' => 4000, 'version' => 2]);

    $rows = DB::table('prv_retention_rules')->where('category', 'employees.master')->orderBy('version')->get();
    expect($rows)->toHaveCount(2)
        ->and((bool) $rows[0]->active)->toBeFalse()
        ->and((bool) $rows[1]->active)->toBeTrue()
        ->and((int) $rows[1]->retain_days)->toBe(4000)
        ->and($rows[1]->updated_by)->toBe($this->user->ulid);

    $audit = DB::table('aud_logs')->where('action', 'privacy.retention_rules_updated')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->subject_type)->toBe('privacy.retention_rules')
        ->and($audit->reason)->toBe('Annual DPO review');
    $changes = json_decode((string) $audit->changes, true);
    expect($changes['after']['categories'])->toBe(['employees.master'])
        ->and($changes['after']['versions'])->toBe(['employees.master' => 2]);
});

it('answers 200 without a new version when nothing changes', function (): void {
    $this->satisfyReauth();

    $this->putJson('/api/v1/privacy/retention-rules', [
        'rules' => [['category' => 'employees.master', 'retain_days' => 3650, 'basis_note' => 'Employee master data: 10 years after separation.']],
        'reason' => 'No change',
    ])->assertOk();

    expect(DB::table('prv_retention_rules')->where('category', 'employees.master')->count())->toBe(1)
        ->and(DB::table('aud_logs')->where('action', 'privacy.retention_rules_updated')->count())->toBe(0);
});

it('rejects a value below the statutory floor', function (string $category, int $days): void {
    $this->satisfyReauth();

    $this->putJson('/api/v1/privacy/retention-rules', [
        'rules' => [['category' => $category, 'retain_days' => $days, 'basis_note' => 'Too short.']],
        'reason' => 'Test floor',
    ])->assertStatus(422)->assertJsonPath('code', 'RETENTION_BELOW_FLOOR');

    expect(DB::table('prv_retention_rules')->where('category', $category)->count())->toBe(1);
})->with([
    ['payroll.records', 3649],
    ['reporting.payroll_entries', 3649],
    ['sales.discount_references', 3649],
    ['employees.master', 3649],
    ['audit.archive', 3649],
    ['audit.logs', 364],
]);

it('rejects an unknown category', function (): void {
    $this->satisfyReauth();

    $this->putJson('/api/v1/privacy/retention-rules', [
        'rules' => [['category' => 'marketing.leads', 'retain_days' => 30, 'basis_note' => 'Not in the register.']],
        'reason' => 'Test unknown',
    ])->assertStatus(422)->assertJsonPath('code', 'RETENTION_UNKNOWN_CATEGORY');
});

it('requires a recent re-authentication', function (): void {
    $this->putJson('/api/v1/privacy/retention-rules', [
        'rules' => [['category' => 'employees.master', 'retain_days' => 4000, 'basis_note' => 'No reauth.']],
        'reason' => 'No reauth',
    ])->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('forbids a read-only role', function (): void {
    $this->signInAs(['TEST_AUDITOR']);

    $this->getJson('/api/v1/privacy/retention-rules')->assertForbidden();
});
