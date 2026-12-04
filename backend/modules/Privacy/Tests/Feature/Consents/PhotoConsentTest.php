<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-04');

beforeEach(function (): void {
    Storage::fake('s3');
    $this->hr = $this->signInAs(['HR']);
    $this->employee = EmployeeFixtures::employee(['first_name' => 'Pia', 'surname' => 'Photo']);
});

function uploadWithConsent(object $test, ?string $consent = '1'): TestResponse
{
    $body = ['photo' => UploadedFile::fake()->image('p.jpg', 60, 60)] + ($consent === null ? [] : ['consent' => $consent]);

    return $test->post("/api/v1/employees/{$test->employee->ulid}/photo", $body, ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x']);
}

it('records a photo consent with evidence when a photo is uploaded', function (): void {
    uploadWithConsent($this)->assertOk();

    $consent = DB::table('prv_consents')->where('employee_ulid', $this->employee->ulid)->first();
    expect($consent->purpose)->toBe('photo')->and($consent->withdrawn_at)->toBeNull();
    expect(json_decode((string) $consent->evidence, true))->toMatchArray(['method' => 'recorded_by_hr', 'recorded_by' => $this->hr->ulid]);

    uploadWithConsent($this)->assertOk();
    expect(DB::table('prv_consents')->where('employee_ulid', $this->employee->ulid)->count())->toBe(1);
});

it('still refuses an upload without consent', function (): void {
    uploadWithConsent($this, null)->assertUnprocessable()->assertJsonPath('code', 'PHOTO_CONSENT_REQUIRED');
    expect(DB::table('prv_consents')->count())->toBe(0);
});

it('withdraws consent: the photo is deleted and the event audited without PI', function (): void {
    uploadWithConsent($this)->assertOk();
    $key = (string) DB::table('hr_employees')->where('ulid', $this->employee->ulid)->value('photo_key');
    expect(Storage::disk('s3')->exists($key))->toBeTrue();

    $this->postJson("/api/v1/employees/{$this->employee->ulid}/consents/photo/withdraw")->assertOk()
        ->assertJsonPath('data.purpose', 'photo')->assertJsonPath('data.withdrawn_at', fn ($v) => is_string($v));

    $row = DB::table('hr_employees')->where('ulid', $this->employee->ulid)->first();
    expect($row->photo_key)->toBeNull()->and($row->photo_consent_at)->toBeNull();
    expect(Storage::disk('s3')->exists($key))->toBeFalse();
    $audit = (string) DB::table('aud_logs')->where('action', 'privacy.consent_withdrawn')->value('changes');
    expect($audit)->toContain('photo')->not->toContain('Pia');

    $this->postJson("/api/v1/employees/{$this->employee->ulid}/consents/photo/withdraw")->assertStatus(409)->assertJsonPath('code', 'CONSENT_NOT_ACTIVE');
});

it('gives consent again on the next upload after a withdrawal', function (): void {
    uploadWithConsent($this)->assertOk();
    $this->postJson("/api/v1/employees/{$this->employee->ulid}/consents/photo/withdraw")->assertOk();

    uploadWithConsent($this)->assertOk();

    expect(DB::table('prv_consents')->where('employee_ulid', $this->employee->ulid)->whereNull('withdrawn_at')->count())->toBe(1)
        ->and(DB::table('prv_consents')->where('employee_ulid', $this->employee->ulid)->count())->toBe(2);
});

it('lists consents for privacy.manage only', function (): void {
    uploadWithConsent($this)->assertOk();
    $this->getJson('/api/v1/privacy/consents')->assertForbidden();

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $list = $this->getJson('/api/v1/privacy/consents')->assertOk();
    expect($list->json('data.0'))->toMatchArray(['employee_id' => $this->employee->ulid, 'purpose' => 'photo', 'active' => true])
        ->and($list->json('meta.page.total'))->toBe(1);
});

it('rejects an unknown purpose', function (): void {
    $this->postJson("/api/v1/employees/{$this->employee->ulid}/consents/marketing/withdraw")->assertNotFound();
});
