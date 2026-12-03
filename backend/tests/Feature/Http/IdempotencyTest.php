<?php

declare(strict_types=1);

use App\Console\Commands\Testing\FireIdempotentRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Infrastructure\Idempotency\RequestHash;
use Modules\Shared\Infrastructure\NullActorResolver;
use Tests\Feature\Http\Support\FixedActorResolver;
use Tests\Feature\Http\Support\HttpTestDoubles;

pest()->group('control:VAL-07');

const IDEM_KEY = '0b9e2c4a-6f1d-4c3b-9a8e-2d5f7c1b3e4a';
const IDEM_PATH = '/api/v1/_test/idempotent';

function idempotentPost(string $body, ?string $key = IDEM_KEY): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($key !== null) {
        $server['HTTP_IDEMPOTENCY_KEY'] = $key;
    }

    return test()->call('POST', IDEM_PATH, [], [], [], $server, $body);
}

function idempotencyRow(string $user = FixedActorResolver::DEFAULT_ULID, string $key = IDEM_KEY): ?object
{
    return DB::table('sys_idempotency_keys')->where('user_ulid', $user)->where('idem_key', $key)->first();
}

beforeEach(function (): void {
    HttpTestDoubles::signIn($this->app);
});

it('runs the handler on first use and stores the response', function (): void {
    idempotentPost('{"a":1}')
        ->assertStatus(201)
        ->assertExactJson(['count' => 1])
        ->assertHeaderMissing('Idempotent-Replayed');

    $row = idempotencyRow();
    expect($row->response_status)->toBe(201)
        ->and(json_decode($row->response_body, true))->toBe(['count' => 1])
        ->and($row->method)->toBe('POST')
        ->and($row->path)->toBe(IDEM_PATH)
        ->and($row->request_hash)->toBe(RequestHash::compute('POST', IDEM_PATH, '{"a":1}'));
});

it('replays the stored response for the same key and body without running the handler again', function (): void {
    idempotentPost('{"a":1}')->assertStatus(201);

    idempotentPost('{"a":1}')
        ->assertStatus(201)
        ->assertExactJson(['count' => 1])
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertHeader('Content-Type', 'application/json; charset=utf-8');

    expect(Cache::get('test:idempotent:count'))->toBe(1);
});

it('treats a body with reordered keys as the same request', function (): void {
    idempotentPost('{"a":1,"b":{"y":2,"x":1}}')->assertStatus(201);

    idempotentPost('{"b":{"x":1,"y":2},"a":1}')->assertStatus(201)->assertHeader('Idempotent-Replayed', 'true');
});

it('rejects the same key with a different body with 422 IDEMPOTENCY_KEY_REUSED', function (): void {
    idempotentPost('{"a":1}')->assertStatus(201);

    idempotentPost('{"a":2}')
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');

    expect(Cache::get('test:idempotent:count'))->toBe(1);
});

it('requires the header with 428 IDEMPOTENCY_KEY_REQUIRED', function (): void {
    idempotentPost('{"a":1}', null)
        ->assertStatus(428)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

    expect(Cache::get('test:idempotent:count'))->toBeNull();
});

it('rejects a key that is neither a UUID nor a ULID with 400 IDEMPOTENCY_KEY_INVALID', function (string $key): void {
    idempotentPost('{"a":1}', $key)
        ->assertStatus(400)
        ->assertJsonPath('code', 'IDEMPOTENCY_KEY_INVALID');
})->with(['abc', 'not-a-uuid-0000-0000-000000000000', str_repeat('A', 65), '01JD5Z8Q3N4M6P7R8S9T0V1W2']);

it('accepts a ULID key', function (): void {
    idempotentPost('{"a":1}', '01JD5Z8Q3N4M6P7R8S9T0V1W2X')->assertStatus(201);
});

it('answers 401 when nobody is signed in', function (): void {
    $this->app->instance(ActorResolver::class, new NullActorResolver);

    idempotentPost('{"a":1}')->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('keeps keys per user', function (): void {
    idempotentPost('{"a":1}')->assertStatus(201)->assertExactJson(['count' => 1]);

    HttpTestDoubles::signIn($this->app, '01JD5Z8Q3N4M6P7R8S9T0V1W2Y');
    idempotentPost('{"a":1}')->assertStatus(201)->assertExactJson(['count' => 2])->assertHeaderMissing('Idempotent-Replayed');
});

it('answers 409 IDEMPOTENCY_IN_PROGRESS while the first request is still running (Review Focus 1)', function (): void {
    DB::table('sys_idempotency_keys')->insert([
        'idem_key' => IDEM_KEY,
        'user_ulid' => FixedActorResolver::DEFAULT_ULID,
        'method' => 'POST',
        'path' => IDEM_PATH,
        'request_hash' => RequestHash::compute('POST', IDEM_PATH, '{"a":1}'),
        'response_status' => 0,
        'response_body' => 'null',
        'created_at' => gmdate('Y-m-d H:i:s.000000'),
    ]);

    idempotentPost('{"a":1}')
        ->assertStatus(409)
        ->assertJsonPath('code', 'IDEMPOTENCY_IN_PROGRESS');

    expect(Cache::get('test:idempotent:count'))->toBeNull()
        ->and(idempotencyRow()->response_status)->toBe(0);
});

it('removes the row after a 500 so a retry runs the handler again', function (): void {
    config(['logging.default' => 'null']);

    idempotentPost('{"fail":true}')->assertStatus(500);
    expect(idempotencyRow())->toBeNull();

    idempotentPost('{"fail":true}')->assertStatus(500);
    expect(Cache::get('test:idempotent:count'))->toBe(2);
});

it('stores and replays 4xx responses', function (): void {
    idempotentPost('{"reject":true}')->assertStatus(422)->assertJsonPath('code', 'SAMPLE_RULE');

    idempotentPost('{"reject":true}')
        ->assertStatus(422)
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'SAMPLE_RULE');

    expect(Cache::get('test:idempotent:count'))->toBe(1);
});

it('treats rows older than 24 hours as absent', function (): void {
    DB::table('sys_idempotency_keys')->insert([
        'idem_key' => IDEM_KEY,
        'user_ulid' => FixedActorResolver::DEFAULT_ULID,
        'method' => 'POST',
        'path' => IDEM_PATH,
        'request_hash' => RequestHash::compute('POST', IDEM_PATH, '{"old":true}'),
        'response_status' => 201,
        'response_body' => '{"count":99}',
        'created_at' => gmdate('Y-m-d H:i:s.000000', time() - 25 * 3600),
    ]);

    idempotentPost('{"a":1}')->assertStatus(201)->assertExactJson(['count' => 1])->assertHeaderMissing('Idempotent-Replayed');
});

it('hashes method, path and canonical JSON', function (): void {
    $expected = hash('sha256', "POST\n/api/v1/x\n".'{"a":1,"b":{"c":[3,{"d":1,"e":2}]}}');

    expect(RequestHash::compute('POST', '/api/v1/x', '{"b":{"c":[3,{"e":2,"d":1}]},"a":1}'))->toBe($expected)
        ->and(RequestHash::compute('POST', '/api/v1/x', ''))->toBe(hash('sha256', "POST\n/api/v1/x\nnull"))
        ->and(RequestHash::compute('PUT', '/api/v1/x', '{"a":1}'))->not->toBe(RequestHash::compute('POST', '/api/v1/x', '{"a":1}'));
});

it('keeps the fire-idempotent command out of non-testing environments', function (): void {
    $command = new FireIdempotentRequest;
    expect($command->isEnabled())->toBeTrue();

    $this->app['env'] = 'production';
    try {
        expect($command->isEnabled())->toBeFalse();
    } finally {
        $this->app['env'] = 'testing';
    }
});
