<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-05');

const HOLD_SUBJECT = '01KB0000000000000000000001';

beforeEach(function (): void {
    $this->user = $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();
});

it('places a hold and lists it', function (): void {
    $response = $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee',
        'subject_ulid' => HOLD_SUBJECT,
        'reason' => 'Litigation hold, case 2026-001',
    ])->assertCreated();

    $id = $response->json('data.id');
    expect($id)->toMatch('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/')
        ->and($response->json('data.active'))->toBeTrue()
        ->and($response->json('data.subject_type'))->toBe('employee');

    $row = DB::table('prv_legal_holds')->where('ulid', $id)->first();
    expect($row)->not->toBeNull()
        ->and($row->subject_ulid)->toBe(HOLD_SUBJECT)
        ->and($row->placed_by)->toBe($this->user->ulid)
        ->and($row->released_at)->toBeNull();

    $list = collect($this->getJson('/api/v1/privacy/legal-holds')->assertOk()->json('data'));
    expect($list->firstWhere('id', $id))->toMatchArray(['subject_ulid' => HOLD_SUBJECT, 'active' => true]);

    $audit = DB::table('aud_logs')->where('action', 'privacy.legal_hold_placed')->first();
    expect($audit)->not->toBeNull()->and($audit->subject_ulid)->toBe($id);
});

it('releases a hold but keeps the row', function (): void {
    $id = $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee',
        'subject_ulid' => HOLD_SUBJECT,
        'reason' => 'Litigation hold, case 2026-001',
    ])->assertCreated()->json('data.id');

    $this->postJson('/api/v1/privacy/legal-holds/'.$id.'/release', ['reason' => 'Case closed'])
        ->assertOk()
        ->assertJsonPath('data.active', false)
        ->assertJsonPath('data.released_by', $this->user->ulid);

    $row = DB::table('prv_legal_holds')->where('ulid', $id)->first();
    expect($row)->not->toBeNull()
        ->and($row->released_at)->not->toBeNull()
        ->and($row->released_by)->toBe($this->user->ulid);
    expect(DB::table('aud_logs')->where('action', 'privacy.legal_hold_released')->where('subject_ulid', $id)->exists())->toBeTrue();
});

it('refuses a second active hold for the same subject', function (): void {
    $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'First',
    ])->assertCreated();

    $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'Second',
    ])->assertStatus(409)->assertJsonPath('code', 'LEGAL_HOLD_ACTIVE');

    expect(DB::table('prv_legal_holds')->where('subject_ulid', HOLD_SUBJECT)->count())->toBe(1);
});

it('refuses to release twice and answers 404 for an unknown hold', function (): void {
    $id = $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'First',
    ])->assertCreated()->json('data.id');

    $this->postJson('/api/v1/privacy/legal-holds/'.$id.'/release', ['reason' => 'Closed'])->assertOk();
    $this->postJson('/api/v1/privacy/legal-holds/'.$id.'/release', ['reason' => 'Again'])
        ->assertStatus(409)->assertJsonPath('code', 'LEGAL_HOLD_ALREADY_RELEASED');

    $this->postJson('/api/v1/privacy/legal-holds/01KB0000000000000000000099/release', ['reason' => 'Missing'])
        ->assertNotFound();
});

it('validates the subject type and ULID', function (): void {
    $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'terminal', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'Wrong type',
    ])->assertUnprocessable()->assertJsonStructure(['errors' => ['subject_type']]);

    $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => 'not-a-ulid', 'reason' => 'Wrong id',
    ])->assertUnprocessable()->assertJsonStructure(['errors' => ['subject_ulid']]);
});

it('requires re-authentication to release', function (): void {
    $id = $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'First',
    ])->assertCreated()->json('data.id');

    $this->withSession([SessionKeys::REAUTH_UNTIL => null]);
    $this->postJson('/api/v1/privacy/legal-holds/'.$id.'/release', ['reason' => 'No reauth'])
        ->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('forbids a read-only role', function (): void {
    $this->signInAs(['TEST_AUDITOR']);

    $this->getJson('/api/v1/privacy/legal-holds')->assertForbidden();
    $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'Forbidden',
    ])->assertForbidden();
});

it('audits without personal data in the changed fields', function (): void {
    $id = $this->postJson('/api/v1/privacy/legal-holds', [
        'subject_type' => 'employee', 'subject_ulid' => HOLD_SUBJECT, 'reason' => 'Litigation hold',
    ])->assertCreated()->json('data.id');

    $changes = (string) DB::table('aud_logs')->where('action', 'privacy.legal_hold_placed')->where('subject_ulid', $id)->value('changes');
    expect($changes)->not->toContain('Litigation')->not->toContain('Ana')->not->toContain(HOLD_SUBJECT);
});
