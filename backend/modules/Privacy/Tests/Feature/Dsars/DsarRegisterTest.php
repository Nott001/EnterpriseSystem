<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-04', 'control:VAL-05', 'control:VAL-08');

beforeEach(function (): void {
    Storage::fake('s3');
    app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-04T10:00:00Z')));
    $this->dpo = $this->signInAs(['ADMIN']);
    $department = EmployeeFixtures::department('OPS', 'Operations');
    $position = EmployeeFixtures::position($department, 'CLERK', 'Clerk');
    $this->employee = EmployeeFixtures::employee(['first_name' => 'Dana', 'surname' => 'Delta'], $department, $position);
});

function createDsar(object $test, array $overrides = []): array
{
    return $test->postJson('/api/v1/privacy/dsars', array_merge([
        'type' => 'access',
        'requester_name' => 'Requester Rivera',
        'requester_contact' => 'rivera@example.test',
        'subject_employee_id' => $test->employee->ulid,
    ], $overrides))->assertCreated()->json('data');
}

it('logs a request with a working-day due date, an event and an audit entry without PI', function (): void {
    $dsar = createDsar($this);

    expect($dsar)->toMatchArray([
        'type' => 'access',
        'status' => 'received',
        'due_at' => '2026-12-25T15:59:59.999Z',
        'requester_name' => 'Requester Rivera',
    ])->and($dsar['subject'])->toMatchArray(['employee_id' => $this->employee->ulid, 'display_name' => 'Delta, Dana S.']);

    $row = DB::table('prv_dsars')->where('ulid', $dsar['id'])->first();
    expect($row->requester_name_enc)->not->toContain('Rivera');
    expect(DB::table('prv_dsar_events')->where('dsar_id', $row->id)->value('action'))->toBe('received');

    $audit = (string) DB::table('aud_logs')->where('action', 'privacy.dsar_received')->value('changes');
    expect($audit)->not->toContain('Rivera')->not->toContain('rivera@')->not->toContain('Dana');
});

it('fills the linked user account into the subject', function (): void {
    $user = $this->makeUser(['EMPLOYEE']);
    DB::table('iam_users')->where('id', $user->id)->update(['employee_ulid' => $this->employee->ulid]);

    $dsar = createDsar($this);

    expect($dsar['subject']['user_id'])->toBe($user->ulid);
});

it('needs an existing linked employee or user', function (): void {
    $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'access', 'requester_name' => 'R', 'requester_contact' => 'c',
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'access', 'requester_name' => 'R', 'requester_contact' => 'c',
        'subject_employee_id' => '01JAAAAAAAAAAAAAAAAAAAAAAA',
    ])->assertUnprocessable();
});

it('rejects a card number typed into the requester fields', function (): void {
    $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'access', 'requester_name' => 'R', 'requester_contact' => '4111 1111 1111 1111',
        'subject_employee_id' => $this->employee->ulid,
    ])->assertUnprocessable()->assertJsonValidationErrors('requester_contact', 'errors');
});

it('keeps requester details out of the list', function (): void {
    createDsar($this);

    $list = $this->getJson('/api/v1/privacy/dsars')->assertOk();
    expect($list->json('meta.page.total'))->toBe(1)
        ->and(json_encode($list->json('data')))->not->toContain('Rivera')->not->toContain('rivera@');
    expect($list->json('data.0.subject.display_name'))->toBe('Delta, Dana S.');
});

it('filters the list by status', function (): void {
    createDsar($this);

    expect($this->getJson('/api/v1/privacy/dsars?filter[status]=completed')->assertOk()->json('data'))->toBe([]);
});

it('verifies identity only with a recent step-up', function (): void {
    $dsar = createDsar($this);

    $this->postJson("/api/v1/privacy/dsars/{$dsar['id']}/verify-identity")->assertUnauthorized();

    $this->satisfyReauth();
    $verified = $this->postJson("/api/v1/privacy/dsars/{$dsar['id']}/verify-identity")->assertOk()->json('data');
    expect($verified['status'])->toBe('verified')->and($verified['verified_by'])->toBe($this->dpo->ulid);

    $this->postJson("/api/v1/privacy/dsars/{$dsar['id']}/verify-identity")->assertUnprocessable()->assertJsonPath('code', 'DSAR_INVALID_TRANSITION');
});

it('patches with If-Match and rejects a stale ETag', function (): void {
    $dsar = createDsar($this);
    $etag = $this->getJson("/api/v1/privacy/dsars/{$dsar['id']}")->assertOk()->headers->get('ETag');

    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['outcome' => 'Called back.'])->assertStatus(428);
    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['outcome' => 'Called back.'], ['If-Match' => $etag])->assertOk();
    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['outcome' => 'Again.'], ['If-Match' => $etag])->assertStatus(412);
});

it('denies with a legal basis and never without one', function (): void {
    $dsar = createDsar($this);
    $etag = fn () => $this->getJson("/api/v1/privacy/dsars/{$dsar['id']}")->headers->get('ETag');

    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['status' => 'denied'], ['If-Match' => $etag()])
        ->assertUnprocessable()->assertJsonPath('code', 'DSAR_DENIAL_NEEDS_BASIS');

    $denied = $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['status' => 'denied', 'legal_basis_note' => 'Manifestly unfounded (Sec. 34).'], ['If-Match' => $etag()])
        ->assertOk()->json('data');
    expect($denied['status'])->toBe('denied')->and($denied['closed_at'])->not->toBeNull();
});

it('moves a verified request to in progress, and records a correction as opened', function (): void {
    $dsar = createDsar($this, ['type' => 'correction']);
    $this->satisfyReauth();
    $this->postJson("/api/v1/privacy/dsars/{$dsar['id']}/verify-identity")->assertOk();
    $etag = $this->getJson("/api/v1/privacy/dsars/{$dsar['id']}")->headers->get('ETag');

    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['status' => 'in_progress'], ['If-Match' => $etag])->assertOk();

    $actions = collect($this->getJson("/api/v1/privacy/dsars/{$dsar['id']}")->json('data.events'))->pluck('action')->all();
    expect($actions)->toBe(['received', 'verified', 'in_progress', 'correction_opened']);
});

it('extends the due date once, with a reason', function (): void {
    $dsar = createDsar($this);
    $etag = fn () => $this->getJson("/api/v1/privacy/dsars/{$dsar['id']}")->headers->get('ETag');

    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['due_at' => '2027-01-15T15:59:59Z'], ['If-Match' => $etag()])
        ->assertUnprocessable()->assertJsonValidationErrors('reason', 'errors');
    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['due_at' => '2027-01-15T15:59:59Z', 'reason' => 'Holidays'], ['If-Match' => $etag()])
        ->assertOk()->assertJsonPath('data.due_at', '2027-01-15T15:59:59.000Z');
    $this->patchJson("/api/v1/privacy/dsars/{$dsar['id']}", ['due_at' => '2027-01-20T15:59:59Z', 'reason' => 'Again'], ['If-Match' => $etag()])
        ->assertStatus(409)->assertJsonPath('code', 'DSAR_DUE_ALREADY_EXTENDED');
});

it('stores a PDF attachment privately and serves it only as a download', function (): void {
    $dsar = createDsar($this);
    $pdf = UploadedFile::fake()->createWithContent('id-proof.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n%%EOF\n");

    $attachment = $this->post("/api/v1/privacy/dsars/{$dsar['id']}/attachments", ['file' => $pdf], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x'])
        ->assertCreated()->json('data');
    expect($attachment['media_type'])->toBe('application/pdf')->and($attachment)->not->toHaveKey('object_key');

    $download = $this->get("/api/v1/privacy/dsars/{$dsar['id']}/attachments/{$attachment['id']}")->assertOk();
    expect($download->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($download->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($download->headers->get('Content-Type'))->toBe('application/pdf');

    $key = (string) DB::table('prv_dsar_attachments')->value('object_key');
    expect($key)->toStartWith("privacy/dsars/{$dsar['id']}/")->not->toContain('id-proof');
});

it('re-encodes an image attachment and rejects anything else', function (): void {
    $dsar = createDsar($this);

    $this->post("/api/v1/privacy/dsars/{$dsar['id']}/attachments", ['file' => UploadedFile::fake()->image('a.png', 40, 40)], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x'])
        ->assertCreated()->assertJsonPath('data.media_type', 'image/png');

    $exe = UploadedFile::fake()->createWithContent('a.pdf', "MZ\x90\x00 this is not a pdf");
    $this->post("/api/v1/privacy/dsars/{$dsar['id']}/attachments", ['file' => $exe], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x'])
        ->assertUnprocessable();
});

it('keeps the register from read-only roles and cashiers', function (string $role): void {
    $this->signInAs([$role]);

    $this->getJson('/api/v1/privacy/dsars')->assertForbidden();
})->with(['TEST_AUDITOR', 'CASHIER']);
