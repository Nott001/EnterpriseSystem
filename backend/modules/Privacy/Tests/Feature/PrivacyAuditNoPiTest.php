<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:LOG-03');

// ADR 037 item 27, acceptance 6: every privacy action is audited, and no personal data reaches aud_logs.changes
// or the disposal log. Distinctive strings make a leak easy to find.
it('audits every privacy action without personal data', function (): void {
    Storage::fake('s3');
    Storage::fake('exports');
    Mail::fake();
    $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();
    $pi = ['Zebedee', 'Quixote', 'zq@example.test', '0917-555-0199', 'Xanadu Street', 'Ultraviolet breach text'];
    $employee = EmployeeFixtures::employee(['first_name' => 'Zebedee', 'surname' => 'Quixote', 'personal_email' => 'zq@example.test']);
    DB::table('hr_employees')->where('ulid', $employee->ulid)->update(['status' => 'separated', 'date_separated' => '2026-01-31']);

    // Access first: the erasure anonymizes the employee, who can then no longer be named in a request.
    $access = $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'access', 'requester_name' => 'Zebedee Quixote', 'requester_contact' => 'zq@example.test',
        'subject_employee_id' => $employee->ulid,
    ])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/privacy/dsars/{$access}/verify-identity")->assertOk();
    $this->postJson("/api/v1/privacy/dsars/{$access}/export")->assertCreated();

    $dsar = $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'erasure', 'requester_name' => 'Zebedee Quixote', 'requester_contact' => '0917-555-0199 Xanadu Street',
        'subject_employee_id' => $employee->ulid,
    ])->assertCreated()->json('data.id');
    $this->post("/api/v1/privacy/dsars/{$dsar}/attachments", ['file' => UploadedFile::fake()->image('id.png', 20, 20)],
        ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x'])->assertCreated();
    $this->postJson("/api/v1/privacy/dsars/{$dsar}/verify-identity")->assertOk();
    $this->postJson("/api/v1/privacy/dsars/{$dsar}/anonymize", [], ['Idempotency-Key' => '01JKEYCCCCCCCCCCCCCCCCCCCC'])->assertOk();
    $this->postJson("/api/v1/privacy/dsars/{$dsar}/close")->assertOk();

    $hold = $this->postJson('/api/v1/privacy/legal-holds', ['subject_type' => 'dsar', 'subject_ulid' => $access, 'reason' => 'Counsel review'])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/privacy/legal-holds/{$hold}/release", ['reason' => 'Review done'])->assertOk();
    $this->putJson('/api/v1/privacy/retention-rules', ['rules' => [['category' => 'identity.login_attempts', 'retain_days' => 120, 'basis_note' => 'Longer review window']], 'reason' => 'DPO review'])->assertOk();
    $this->postJson('/api/v1/privacy/retention/dry-run')->assertOk();
    $this->artisan('privacy:retention')->assertSuccessful();

    $incident = $this->postJson('/api/v1/privacy/incidents', [
        'title' => 'Ultraviolet breach text', 'category' => 'privacy', 'severity' => 'high', 'discovered_at' => '2026-12-01T00:00:00Z',
        'is_personal_data_breach' => true, 'data_affected' => 'Zebedee Quixote payslip',
    ])->assertCreated()->json('data');
    $this->postJson("/api/v1/privacy/incidents/{$incident['id']}/events", ['note' => 'Called Zebedee'])->assertCreated();
    $this->patchJson("/api/v1/privacy/incidents/{$incident['id']}", ['containment_actions' => 'Recalled the Zebedee mail'], ['If-Match' => $this->getJson("/api/v1/privacy/incidents/{$incident['id']}")->headers->get('ETag')])->assertOk();

    $actions = DB::table('aud_logs')->where('action', 'like', 'privacy.%')->pluck('action')->unique()->values()->all();
    expect($actions)->toContain(
        'privacy.dsar_received', 'privacy.dsar_attachment_added', 'privacy.dsar_updated', 'privacy.dsar_anonymized', 'privacy.dsar_closed',
        'privacy.dsar_exported', 'privacy.legal_hold_placed', 'privacy.legal_hold_released', 'privacy.retention_rules_updated',
        'privacy.incident_recorded', 'privacy.incident_note_added', 'privacy.incident_updated',
    );

    $changes = DB::table('aud_logs')->pluck('changes')->implode("\n");
    $disposal = json_encode(DB::table('prv_disposal_log')->get());
    foreach ($pi as $needle) {
        expect($changes)->not->toContain($needle)
            ->and($disposal)->not->toContain($needle);
    }
});
