<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\Exceptions\PreconditionRequired;
use Modules\Shared\Http\Concerns\HandlesETags;
use Tests\Feature\Http\Support\HttpTestDoubles;

const ETAG_ULID = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';

function etagHelper(): object
{
    return new class
    {
        use HandlesETags {
            etag as public;
            assertIfMatch as public;
        }
    };
}

beforeEach(function (): void {
    HttpTestDoubles::signIn($this->app);
});

it('builds the ETag from the first 32 hex chars of sha256(ulid:version)', function (): void {
    expect(etagHelper()->etag(ETAG_ULID, 3))->toBe('"'.substr(hash('sha256', ETAG_ULID.':3'), 0, 32).'"');
});

it('returns an ETag on GET', function (): void {
    $this->getJson('/api/v1/_test/etag')
        ->assertOk()
        ->assertHeader('ETag', etagHelper()->etag(ETAG_ULID, 1))
        ->assertJsonPath('meta.etag', etagHelper()->etag(ETAG_ULID, 1));
});

it('requires If-Match on PATCH with 428 IF_MATCH_REQUIRED', function (): void {
    $this->patchJson('/api/v1/_test/etag', [])
        ->assertStatus(428)
        ->assertJsonPath('code', 'IF_MATCH_REQUIRED');
});

it('rejects a stale tag with 412 ETAG_MISMATCH', function (): void {
    $this->patchJson('/api/v1/_test/etag', [], ['If-Match' => etagHelper()->etag(ETAG_ULID, 0)])
        ->assertStatus(412)
        ->assertJsonPath('code', 'ETAG_MISMATCH');
});

it('accepts the current tag and returns the new ETag', function (): void {
    $current = $this->getJson('/api/v1/_test/etag')->headers->get('ETag');

    $this->patchJson('/api/v1/_test/etag', [], ['If-Match' => $current])
        ->assertOk()
        ->assertHeader('ETag', etagHelper()->etag(ETAG_ULID, 2));

    $this->patchJson('/api/v1/_test/etag', [], ['If-Match' => $current])->assertStatus(412);
});

it('matches any tag in a list but never * or weak tags', function (): void {
    $helper = etagHelper();
    $current = $helper->etag(ETAG_ULID, 1);
    $request = fn (string $ifMatch): Request => Request::create('/x', 'PATCH', server: ['HTTP_IF_MATCH' => $ifMatch]);

    $helper->assertIfMatch($request('"0000", '.$current), $current);

    expect(fn () => $helper->assertIfMatch($request('*'), $current))->toThrow(PreconditionFailed::class)
        ->and(fn () => $helper->assertIfMatch($request('W/'.$current), $current))->toThrow(PreconditionFailed::class)
        ->and(fn () => $helper->assertIfMatch($request('  '), $current))->toThrow(PreconditionRequired::class);
});
