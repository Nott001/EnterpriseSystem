<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Identity\Privacy\UserPersonalData;
use Modules\Shared\Application\Privacy\SubjectRef;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:VAL-05');

// ADR 043: account holders change their own display name and profile picture.

function avatarJpeg(int $width = 600, int $height = 400): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 80, 40));
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

function uploadAvatar(mixed $test, UploadedFile $file): TestResponse
{
    return $test->post('/api/v1/me/avatar', ['image' => $file], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x']);
}

beforeEach(function (): void {
    Storage::fake('s3');
    $this->user = $this->signInAs(['CASHIER'], ['display_name' => 'Old Name']);
});

it('renames the account holder with If-Match, audits it without the name, and refuses a stale ETag', function (): void {
    $etag = $this->getJson('/api/v1/me/profile')->assertOk()->assertJsonPath('data.display_name', 'Old Name')->headers->get('ETag');

    $this->patchJson('/api/v1/me/profile', ['display_name' => '  New Name '])->assertStatus(428);
    $this->patchJson('/api/v1/me/profile', ['display_name' => 'New Name'], ['If-Match' => (string) $etag])
        ->assertOk()->assertJsonPath('data.display_name', 'New Name');
    $this->patchJson('/api/v1/me/profile', ['display_name' => 'Again'], ['If-Match' => (string) $etag])->assertStatus(412);

    $audit = DB::table('aud_logs')->where('action', 'user.profile_updated')->where('subject_ulid', $this->user->ulid)->first();
    expect($audit)->not->toBeNull()
        ->and((string) $audit->changes)->not->toContain('Old Name')
        ->and((string) $audit->changes)->not->toContain('New Name');
});

it('changes only the display name: username, email and roles are refused', function (): void {
    $etag = (string) $this->getJson('/api/v1/me/profile')->headers->get('ETag');

    $this->patchJson('/api/v1/me/profile', ['display_name' => 'Name', 'email' => 'me@example.test'], ['If-Match' => $etag])->assertStatus(422);
    $this->patchJson('/api/v1/me/profile', ['display_name' => ''], ['If-Match' => $etag])
        ->assertStatus(422)->assertJsonPath('errors.display_name.0', 'Enter your display name.');
    $this->patchJson('/api/v1/me/profile', ['display_name' => str_repeat('a', 101)], ['If-Match' => $etag])->assertStatus(422);
});

it('stores the picture as 96 and 256 px WebP, serves it to its owner, and replaces the old objects', function (): void {
    uploadAvatar($this, UploadedFile::fake()->createWithContent('me.jpg', avatarJpeg()))
        ->assertOk()->assertJsonPath('data.has_avatar', true);

    $key = (string) DB::table('iam_users')->where('id', $this->user->id)->value('avatar_key');
    expect($key)->toMatch('#^media/avatars/[0-9a-f]{32}$#')
        ->and(getimagesizefromstring(Storage::disk('s3')->get("{$key}-256.webp")))->toMatchArray([0 => 256, 'mime' => 'image/webp'])
        ->and(getimagesizefromstring(Storage::disk('s3')->get("{$key}-96.webp")))->toMatchArray([0 => 96]);

    $this->get('/api/v1/me/avatar?size=256')->assertOk()->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->getJson('/api/v1/me/avatar?size=999')->assertStatus(400);

    uploadAvatar($this, UploadedFile::fake()->createWithContent('new.jpg', avatarJpeg(300, 300)))->assertOk();
    expect(Storage::disk('s3')->exists("{$key}-96.webp"))->toBeFalse()
        ->and(DB::table('aud_logs')->where('action', 'user.avatar_changed')->count())->toBe(2);
});

it('removes the picture and its objects', function (): void {
    uploadAvatar($this, UploadedFile::fake()->createWithContent('me.jpg', avatarJpeg()))->assertOk();
    $key = (string) DB::table('iam_users')->where('id', $this->user->id)->value('avatar_key');

    $this->deleteJson('/api/v1/me/avatar')->assertOk()->assertJsonPath('data.has_avatar', false);
    expect(Storage::disk('s3')->exists("{$key}-256.webp"))->toBeFalse()
        ->and(DB::table('aud_logs')->where('action', 'user.avatar_removed')->count())->toBe(1);
    $this->getJson('/api/v1/me/avatar')->assertNotFound();
});

it('refuses a file that is not an image, and stores nothing', function (): void {
    uploadAvatar($this, UploadedFile::fake()->createWithContent('me.jpg', '<?php echo 1;'))
        ->assertStatus(422)->assertJsonPath('code', 'UPLOAD_INVALID_IMAGE');

    expect(Storage::disk('s3')->allFiles())->toBe([])
        ->and(DB::table('iam_users')->where('id', $this->user->id)->value('avatar_key'))->toBeNull();
});

it('tells a data subject request whether a picture is on file (ADR 043)', function (): void {
    $provider = app(UserPersonalData::class);
    $subject = new SubjectRef(userUlid: $this->user->ulid);
    expect($provider->collect($subject)->json['account']['profile_picture'])->toBeNull();

    uploadAvatar($this, UploadedFile::fake()->createWithContent('me.jpg', avatarJpeg()))->assertOk();
    expect($provider->collect($subject)->json['account']['profile_picture'])->toBe('present')
        ->and(collect($provider->inventory())->contains(fn ($e) => $e->table === 'iam_users' && $e->field === 'avatar_key'))->toBeTrue();
});
