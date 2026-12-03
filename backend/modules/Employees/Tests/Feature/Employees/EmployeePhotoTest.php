<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:VAL-05');

function photoJpeg(int $width = 1600, int $height = 1200): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 200));
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

/** Inserts an APP1 Exif segment with a fake GPS marker after the SOI. */
function photoWithGps(string $jpeg): string
{
    $payload = "Exif\0\0".'MM'."\0*GPSLatitude=14.5995N;GPSLongitude=120.9842E;SECRET-GPS-MARKER";

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
}

function uploadPhoto(mixed $test, string $ulid, UploadedFile $file, ?string $consent = '1'): TestResponse
{
    $body = ['photo' => $file] + ($consent === null ? [] : ['consent' => $consent]);

    return $test->post('/api/v1/employees/'.$ulid.'/photo', $body, ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x']);
}

beforeEach(function (): void {
    Storage::fake('s3');
    $this->employee = EmployeeFixtures::employee();
    $this->signInAs(['HR']);
});

it('stores an 800 px JPEG and a 96 px thumbnail without EXIF GPS, and records consent', function (): void {
    $upload = photoWithGps(photoJpeg());
    expect($upload)->toContain('SECRET-GPS-MARKER');

    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('me.jpg', $upload))
        ->assertOk()->assertJsonPath('data.has_photo', true)->assertJsonPath('data.photo_consent_at', fn ($v) => is_string($v));

    $key = (string) DB::table('hr_employees')->where('id', $this->employee->id)->value('photo_key');
    expect($key)->toMatch('#^media/employees/[0-9a-f]{32}\.jpg$#');
    $full = Storage::disk('s3')->get($key);
    $thumb = Storage::disk('s3')->get(str_replace('.jpg', '-thumb.jpg', $key));
    expect(getimagesizefromstring($full))->toMatchArray([0 => 800, 1 => 600, 'mime' => 'image/jpeg'])
        ->and(getimagesizefromstring($thumb))->toMatchArray([0 => 96, 1 => 72])
        ->and($full)->not->toContain('SECRET-GPS-MARKER')
        ->and($thumb)->not->toContain('SECRET-GPS-MARKER')
        ->and(DB::table('aud_logs')->where('action', 'employee.photo_updated')->exists())->toBeTrue();
});

it('rejects a PHP file renamed .jpg and leaves nothing stored', function (): void {
    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>'))
        ->assertStatus(422)->assertJsonPath('code', 'UPLOAD_INVALID_IMAGE')->assertJsonPath('errors.photo.0', fn ($m) => is_string($m));

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('refuses an upload without consent', function (?string $consent): void {
    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('me.jpg', photoJpeg(100, 100)), $consent)
        ->assertStatus(422)->assertJsonPath('code', 'PHOTO_CONSENT_REQUIRED')->assertJsonPath('errors.consent.0', 'Confirm the employee agreed to have a photo on file.');

    expect(Storage::disk('s3')->allFiles())->toBe([]);
})->with([null, '0']);

it('replaces a photo, deleting the old objects after the commit', function (): void {
    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('a.jpg', photoJpeg(200, 200)))->assertOk();
    $first = (string) DB::table('hr_employees')->where('id', $this->employee->id)->value('photo_key');

    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('b.jpg', photoJpeg(300, 200)))->assertOk();

    Storage::disk('s3')->assertMissing($first);
    Storage::disk('s3')->assertMissing(str_replace('.jpg', '-thumb.jpg', $first));
    expect(Storage::disk('s3')->allFiles())->toHaveCount(2);
});

it('serves the thumbnail and the full photo privately to employees.read', function (): void {
    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('a.jpg', photoJpeg(200, 100)))->assertOk();

    $thumb = $this->get('/api/v1/employees/'.$this->employee->ulid.'/photo?size=thumb')->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($thumb->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=300')
        ->and(getimagesizefromstring((string) $thumb->getContent())[0])->toBe(96);
    expect(getimagesizefromstring((string) $this->get('/api/v1/employees/'.$this->employee->ulid.'/photo')->assertOk()->getContent())[0])->toBe(200);
    $this->getJson('/api/v1/employees/'.$this->employee->ulid.'/photo?size=huge')->assertStatus(400);
});

it('removes the photo and withdraws consent', function (): void {
    uploadPhoto($this, $this->employee->ulid, UploadedFile::fake()->createWithContent('a.jpg', photoJpeg(200, 200)))->assertOk();

    $this->deleteJson('/api/v1/employees/'.$this->employee->ulid.'/photo')
        ->assertOk()->assertJsonPath('data.has_photo', false)->assertJsonPath('data.photo_consent_at', null);

    expect(Storage::disk('s3')->allFiles())->toBe([])
        ->and(DB::table('aud_logs')->where('action', 'employee.photo_removed')->exists())->toBeTrue();
    $this->getJson('/api/v1/employees/'.$this->employee->ulid.'/photo')->assertNotFound();
});
