<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

pest()->group('control:DATA-04');

beforeEach(function (): void {
    Storage::fake('s3');
    Storage::fake('exports');
    $this->signInAs(['SUPER_ADMIN']);
    $department = EmployeeFixtures::department('OPS', 'Operations');
    $position = EmployeeFixtures::position($department, 'CLERK', 'Clerk');
    $this->a = EmployeeFixtures::employee(['first_name' => 'Alice', 'surname' => 'Alpha', 'sss' => '3411111112', 'tin' => '123-456-111'], $department, $position);
    $this->b = EmployeeFixtures::employee(['first_name' => 'Bob', 'surname' => 'Beta', 'sss' => '3422222222', 'tin' => '123-456-222'], $department, $position);
    $this->userA = $this->linkedEmployeeUser($this->a->ulid);
    $this->userB = $this->linkedEmployeeUser($this->b->ulid);
    $this->periodId('2026-11-A');
    $run = $this->createRun('2026-11-A')->assertCreated()->json('data');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();

    $this->dsar = $this->postJson('/api/v1/privacy/dsars', [
        'type' => 'access', 'requester_name' => 'Alice Alpha', 'requester_contact' => 'alice@example.test',
        'subject_employee_id' => $this->a->ulid,
    ])->assertCreated()->json('data.id');
});

/** @return array<string, string> name => contents */
function openZip(string $bytes, ?string $passphrase): array
{
    $path = tempnam(sys_get_temp_dir(), 'dsar');
    file_put_contents($path, $bytes);
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    if ($passphrase !== null) {
        $zip->setPassword($passphrase);
    }
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[(string) $zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }
    $zip->close();
    unlink($path);

    return $files;
}

it('supports AES-256 ZIP encryption in this PHP build', function (): void {
    expect(ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256))->toBeTrue();
});

it('refuses to export an unverified request', function (): void {
    $this->satisfyReauth();

    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/export")->assertStatus(409)->assertJsonPath('code', 'DSAR_NOT_VERIFIED');
});

it('needs a recent step-up', function (): void {
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/export")->assertUnauthorized();
});

it('builds an encrypted bundle with the subject\'s data from every module and nobody else\'s', function (): void {
    $this->satisfyReauth();
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/verify-identity")->assertOk();

    $response = $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/export")->assertCreated();
    $exportId = $response->json('data.export_id');
    $passphrase = $response->json('data.passphrase');
    expect($passphrase)->toBeString()->toHaveLength(20);

    $download = $this->get("/api/v1/reports/exports/{$exportId}/download")->assertOk();
    expect($download->headers->get('Content-Type'))->toBe('application/zip');
    $bytes = $download->streamedContent();

    $locked = openZip($bytes, null);
    expect(array_filter($locked, fn ($c) => $c !== false))->toBe([]);

    $files = openZip($bytes, $passphrase);
    expect($files)->toHaveKeys(['manifest.json', 'employees.json', 'identity.json', 'payroll.json', 'audit.json', 'sales.json', 'reporting.json', 'privacy.json']);
    $manifest = json_decode((string) $files['manifest.json'], true);
    expect($manifest['dsar_id'])->toBe($this->dsar)
        ->and($manifest['categories'])->toBeArray()
        ->and($manifest['notes'])->toContain('Customer discount references are not linked to any person in this system.');

    $all = implode("\n", array_map('strval', $files));
    expect($all)->toContain('Alice')->toContain('3411111112')
        ->not->toContain('Bob')->not->toContain('Beta')->not->toContain('3422222222')
        ->not->toContain($this->b->ulid)->not->toContain($this->userB->ulid);
});

it('never stores or logs the passphrase, and records the export on the request', function (): void {
    $this->satisfyReauth();
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/verify-identity")->assertOk();
    $passphrase = $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/export")->assertCreated()->json('data.passphrase');

    foreach (['rpt_exports', 'aud_logs', 'prv_dsar_events', 'jobs'] as $table) {
        expect(json_encode(DB::table($table)->get()))->not->toContain($passphrase);
    }
    $events = collect($this->getJson("/api/v1/privacy/dsars/{$this->dsar}")->json('data.events'))->pluck('action');
    expect($events)->toContain('exported');
    expect(DB::table('aud_logs')->where('action', 'privacy.dsar_exported')->exists())->toBeTrue();
});

it('lets only the requesting user download the bundle', function (): void {
    $this->satisfyReauth();
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/verify-identity")->assertOk();
    $exportId = $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/export")->assertCreated()->json('data.export_id');

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $this->get("/api/v1/reports/exports/{$exportId}/download")->assertNotFound();
});

it('guards CSV cells against formula injection', function (): void {
    DB::table('hr_employees')->where('ulid', $this->a->ulid)->update(['city' => '=HYPERLINK("x")']);
    $this->satisfyReauth();
    $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/verify-identity")->assertOk();
    $response = $this->postJson("/api/v1/privacy/dsars/{$this->dsar}/export")->assertCreated();
    $bytes = $this->get('/api/v1/reports/exports/'.$response->json('data.export_id').'/download')->streamedContent();

    $csv = implode("\n", array_filter(openZip($bytes, $response->json('data.passphrase')), fn ($c, $n) => str_ends_with($n, '.csv'), ARRAY_FILTER_USE_BOTH));
    expect($csv)->not->toContain(',=HYPERLINK')->not->toMatch('/^=HYPERLINK/m');
});
