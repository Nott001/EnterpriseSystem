<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Settings\Tests\Feature\Http\Support;
use Tests\Support\SignsIn;

uses(SignsIn::class);

/** A real image built with GD. */
function gdImage(string $type, int $width = 40, int $height = 20): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 30));
    ob_start();
    match ($type) {
        'jpeg' => imagejpeg($image),
        'png' => imagepng($image),
        'webp' => imagewebp($image),
    };

    return (string) ob_get_clean();
}

/** Inserts an APP1 Exif segment carrying a fake GPS tag right after the JPEG SOI marker. */
function withExifGps(string $jpeg): string
{
    $payload = "Exif\0\0".'MM'."\0*GPSLatitude=14.5995N;GPSLongitude=120.9842E;SECRET-GPS-MARKER";
    $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

function uploadLogo(mixed $test, UploadedFile $file): TestResponse
{
    return $test->post('/api/v1/settings/company/logo', ['logo' => $file], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x']);
}

beforeEach(function (): void {
    Storage::fake('s3');
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
});

it('re-encodes a JPEG with EXIF GPS to PNG without metadata', function (): void {
    $jpeg = withExifGps(gdImage('jpeg')).'<?php system($_GET["c"]); ?>';
    expect($jpeg)->toContain('SECRET-GPS-MARKER');

    $response = uploadLogo($this, UploadedFile::fake()->createWithContent('photo.jpg', $jpeg))->assertOk();

    $key = $response->json('data.values.logo_key');
    expect($key)->toMatch('#^media/company/[0-9a-f]{32}\.png$#');
    $response->assertHeader('ETag', Support::etag('company'));
    $stored = Storage::disk('s3')->get($key);
    expect(substr($stored, 0, 8))->toBe("\x89PNG\r\n\x1a\n")
        ->and($stored)->not->toContain('SECRET-GPS-MARKER')
        ->and($stored)->not->toContain('<?php')
        ->and(getimagesizefromstring($stored))->toMatchArray([0 => 40, 1 => 20, 'mime' => 'image/png']);

    $audit = Support::auditRows('settings.logo_updated');
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->subject_type)->toBe('settings.company')
        ->and(json_decode($audit[0]->changes, true))->toEqual(['before' => ['logo_key' => ''], 'after' => ['logo_key' => $key]]);
});

it('accepts PNG and WebP and caps the size at 1024 px keeping the aspect ratio', function (): void {
    uploadLogo($this, UploadedFile::fake()->createWithContent('a.png', gdImage('png')))->assertOk();
    $key = uploadLogo($this, UploadedFile::fake()->createWithContent('b.webp', gdImage('webp', 2048, 512)))
        ->assertOk()->json('data.values.logo_key');

    expect(getimagesizefromstring(Storage::disk('s3')->get($key)))->toMatchArray([0 => 1024, 1 => 256]);
});

it('deletes the previous logo after a new one is saved', function (): void {
    $first = uploadLogo($this, UploadedFile::fake()->createWithContent('a.png', gdImage('png')))->json('data.values.logo_key');
    $second = uploadLogo($this, UploadedFile::fake()->createWithContent('b.png', gdImage('png')))->json('data.values.logo_key');

    Storage::disk('s3')->assertMissing($first);
    Storage::disk('s3')->assertExists($second);
});

it('rejects a PHP file renamed .png with UPLOAD_INVALID_IMAGE', function (): void {
    uploadLogo($this, UploadedFile::fake()->createWithContent('logo.png', '<?php echo "hi"; ?>'))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'UPLOAD_INVALID_IMAGE')
        ->assertJsonPath('errors.logo.0', 'Upload a JPEG, PNG or WebP image.');

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('rejects a GIF', function (): void {
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagegif($image);
    $gif = (string) ob_get_clean();

    uploadLogo($this, UploadedFile::fake()->createWithContent('logo.gif', $gif))
        ->assertUnprocessable()->assertJsonPath('code', 'UPLOAD_INVALID_IMAGE');
});

it('rejects 5 MB + 1 byte', function (): void {
    $png = gdImage('png');
    $big = $png.str_repeat("\0", 5_242_881 - strlen($png));

    uploadLogo($this, UploadedFile::fake()->createWithContent('big.png', $big))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'UPLOAD_INVALID_IMAGE')
        ->assertJsonPath('errors.logo.0', 'The logo must be 5 MB or smaller.');
});

it('rejects unknown fields and a missing file', function (): void {
    $this->post('/api/v1/settings/company/logo', ['other' => 'x'], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x'])
        ->assertUnprocessable()->assertJsonStructure(['errors' => ['logo', 'other']]);
});

it('needs re-auth to upload', function (): void {
    $this->flushSession();
    $this->signInAs(['ADMIN']);
    uploadLogo($this, UploadedFile::fake()->createWithContent('a.png', gdImage('png')))
        ->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('needs settings.manage to upload', function (): void {
    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);
    $this->satisfyReauth();
    uploadLogo($this, UploadedFile::fake()->createWithContent('a.png', gdImage('png')))->assertForbidden();
});

it('serves /company/logo with image/png and nosniff', function (): void {
    $key = uploadLogo($this, UploadedFile::fake()->createWithContent('a.png', gdImage('png')))->json('data.values.logo_key');
    $this->flushSession();
    app('auth')->guard('web')->forgetUser();

    $response = $this->get('/api/v1/company/logo')->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=300')
        ->and($response->getContent())->toBe(Storage::disk('s3')->get($key));
});

it('answers 404 when there is no logo', function (): void {
    $this->getJson('/api/v1/company/logo')->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');

    DB::table('sys_settings')->insert([
        'group' => 'company', 'key' => 'logo_key', 'value' => '"media/company/gone.png"', 'version' => 1, 'updated_at' => '2026-11-30 00:00:00.000000',
    ]);
    $this->getJson('/api/v1/company/logo')->assertNotFound();
});
