<?php

declare(strict_types=1);

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

pest()->group('control:AUTH-01', 'control:AUTH-03', 'control:SESS-01', 'control:SESS-02');

beforeEach(fn () => $this->setUpAuth());

/** @return array<string, mixed> */
function withoutTraceId(array $body): array
{
    unset($body['trace_id']);

    return $body;
}

it('answers unknown user, wrong password and disabled user with the same generic 401', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->makeUser(['EMPLOYEE'], ['username' => 'off.user', 'status' => 'disabled']);

    $unknown = $this->login('nobody.here', self::TEST_PASSWORD)->assertStatus(401);
    $wrong = $this->login('ana.cruz', 'not the right password')->assertStatus(401);
    $disabled = $this->login('off.user', self::TEST_PASSWORD)->assertStatus(401);

    expect($unknown->json('code'))->toBe('AUTH_INVALID_CREDENTIALS')
        ->and($unknown->json('title'))->toBe('Invalid username or password.')
        ->and(withoutTraceId($wrong->json()))->toBe(withoutTraceId($unknown->json()))
        ->and(withoutTraceId($disabled->json()))->toBe(withoutTraceId($unknown->json()));
});

it('verifies against a dummy Argon2id hash when the user does not exist', function (): void {
    $real = app('hash');
    $spy = new class($real) implements Hasher
    {
        /** @var list<array{string, string}> */
        public array $checks = [];

        public function __construct(private Hasher $inner) {}

        public function info($hashedValue): array
        {
            return $this->inner->info($hashedValue);
        }

        public function make($value, array $options = []): string
        {
            return $this->inner->make($value, $options);
        }

        public function check($value, $hashedValue, array $options = []): bool
        {
            $this->checks[] = [(string) $value, (string) $hashedValue];

            return $this->inner->check($value, $hashedValue, $options);
        }

        /** @param list<mixed> $arguments */
        public function __call(string $method, array $arguments): mixed
        {
            return $this->inner->{$method}(...$arguments);
        }

        public function needsRehash($hashedValue, array $options = []): bool
        {
            return $this->inner->needsRehash($hashedValue, $options);
        }
    };
    Hash::swap($spy);
    $this->app->instance('hash', $spy);
    $this->app->instance('hash.driver', $spy);

    $this->login('nobody.here', 'some typed password')->assertStatus(401);

    expect($spy->checks)->toHaveCount(1)
        ->and($spy->checks[0][0])->toBe('some typed password')
        ->and($spy->checks[0][1])->toStartWith('$argon2id$');
});

it('signs in a user without MFA or flags and changes the session ID', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->send('GET', '/api/v1/auth/csrf')->assertNoContent();
    $before = $this->sessionId;

    $this->login(' Ana.Cruz ', self::TEST_PASSWORD)->assertOk()->assertExactJson(['data' => ['status' => 'ok']]);

    expect($this->sessionId)->not->toBe($before)
        ->and(DB::table('sessions')->where('id', $before)->exists())->toBeFalse()
        ->and($this->sessionValue('auth.stage'))->toBe('complete');
    $this->send('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.user.id', $user->ulid);

    $fresh = $user->fresh();
    expect($fresh?->last_login_at?->getTimestamp())->toBe($this->clock->now()->getTimestamp());
    $rows = $this->auditRows('auth.login');
    expect($rows)->toHaveCount(1)->and($rows[0]->outcome)->toBe('success')->and($rows[0]->subject_ulid)->toBe($user->ulid);
});

it('asks for MFA when it is enrolled and keeps the session unauthenticated meanwhile', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->enrollMfa($user);

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk()->assertExactJson(['data' => ['status' => 'mfa_required']]);

    expect($this->sessionValue('auth.stage'))->toBe('pending_mfa')
        ->and($this->sessionValue('auth.pending_user_id'))->toBe($user->id)
        ->and(DB::table('sessions')->where('id', $this->sessionId)->value('user_id'))->toBeNull();
    $this->send('GET', '/api/v1/auth/me')->assertStatus(401);
});

it('asks for a password change when the flag is set', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz', 'must_change_password' => true]);

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk()->assertExactJson(['data' => ['status' => 'password_change_required']]);
    expect($this->sessionValue('auth.stage'))->toBe('password_change');
});

it('asks for MFA enrolment when a role requires it and none is enrolled', function (): void {
    $this->makeUser(['HR'], ['username' => 'hr.user']);

    $this->login('hr.user', self::TEST_PASSWORD)->assertOk()->assertExactJson(['data' => ['status' => 'mfa_enrollment_required']]);
    expect($this->sessionValue('auth.stage'))->toBe('mfa_enrollment');
});

it('records failed attempts without the raw username and audits them', function (): void {
    $user = $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);

    $this->login('nobody.here', 'whatever password')->assertStatus(401);
    $this->login('ana.cruz', 'whatever password')->assertStatus(401);

    $attempts = DB::table('iam_login_attempts')->orderBy('id')->get();
    expect($attempts)->toHaveCount(2)
        ->and($attempts[0]->username_hash)->toBe(hash('sha256', 'nobody.here'))
        ->and((bool) $attempts[1]->succeeded)->toBeFalse();
    $rows = $this->auditRows('auth.login');
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->outcome)->toBe('failed')->and($rows[0]->subject_ulid)->toBeNull()
        ->and($rows[1]->outcome)->toBe('failed')->and($rows[1]->subject_ulid)->toBe($user->ulid)
        ->and(json_encode($rows))->not->toContain('nobody.here')->not->toContain('whatever password');
});

it('rejects unknown fields and missing credentials', function (): void {
    $this->send('POST', '/api/v1/auth/login', ['username' => 'a', 'password' => 'b', 'remember' => true])->assertStatus(422);
    $this->send('POST', '/api/v1/auth/login', ['username' => 'a'])->assertStatus(422);
});

it('starts a new sign-in from scratch, dropping a previous step-up', function (): void {
    $this->makeUser(['EMPLOYEE'], ['username' => 'ana.cruz']);
    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();
    $this->send('POST', '/api/v1/auth/reauth', ['password' => self::TEST_PASSWORD])->assertOk();

    $this->login('ana.cruz', self::TEST_PASSWORD)->assertOk();

    expect($this->sessionValue('auth.reauth_until'))->toBeNull();
});
