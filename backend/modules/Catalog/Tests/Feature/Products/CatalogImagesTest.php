<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Catalog\Tests\Feature\Support\CatalogApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, CatalogApi::class);

pest()->group('control:VAL-05');

function catalogPng(int $width = 1200, int $height = 600): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 60, 30));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function uploadCatalogImage(mixed $test, string $url, string $bytes, string $name = 'x.png'): TestResponse
{
    return $test->post($url, ['image' => UploadedFile::fake()->createWithContent($name, $bytes)], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=x']);
}

beforeEach(function (): void {
    Storage::fake('s3');
    $this->signInAs(['ADMIN']);
});

it('stores 160 and 480 px WebP renditions of a product image and serves them', function (): void {
    $product = $this->product();

    uploadCatalogImage($this, "/api/v1/catalog/products/{$product['id']}/image", catalogPng())->assertOk()->assertJsonPath('data.has_image', true);

    $key = (string) DB::table('cat_products')->where('ulid', $product['id'])->value('image_key');
    expect($key)->toMatch('#^media/catalog/[0-9a-f]{32}$#')
        ->and(getimagesizefromstring(Storage::disk('s3')->get("{$key}-480.webp")))->toMatchArray([0 => 480, 1 => 240, 'mime' => 'image/webp'])
        ->and(getimagesizefromstring(Storage::disk('s3')->get("{$key}-160.webp")))->toMatchArray([0 => 160, 1 => 80]);
    $this->get("/api/v1/catalog/products/{$product['id']}/image?size=160")->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get("/api/v1/catalog/products/{$product['id']}/image?size=999", ['Accept' => 'application/json'])->assertStatus(400);
    expect(DB::table('aud_logs')->where('action', 'product.image_updated')->exists())->toBeTrue();
});

it('rejects a script disguised as an image and keeps nothing', function (): void {
    $product = $this->product();

    uploadCatalogImage($this, "/api/v1/catalog/products/{$product['id']}/image", '<?php echo 1; ?>', 'x.jpg')
        ->assertStatus(422)->assertJsonPath('code', 'UPLOAD_INVALID_IMAGE');
    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('replaces and removes a profile logo, deleting the old objects', function (): void {
    $profile = $this->profile();
    uploadCatalogImage($this, "/api/v1/catalog/profiles/{$profile['id']}/logo", catalogPng())->assertOk()->assertJsonPath('data.has_logo', true);
    uploadCatalogImage($this, "/api/v1/catalog/profiles/{$profile['id']}/logo", catalogPng(300, 300))->assertOk();
    expect(Storage::disk('s3')->allFiles())->toHaveCount(1);

    $this->deleteJson("/api/v1/catalog/profiles/{$profile['id']}/logo")->assertOk()->assertJsonPath('data.has_logo', false);
    expect(Storage::disk('s3')->allFiles())->toBe([]);
    $this->get("/api/v1/catalog/profiles/{$profile['id']}/logo", ['Accept' => 'application/json'])->assertNotFound();
});
