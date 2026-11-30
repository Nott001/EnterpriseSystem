<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Tests\Feature\Auth\Support\DrivesAuth;
use Tests\Support\SignsIn;

uses(SignsIn::class, DrivesAuth::class);

beforeEach(fn () => $this->setUpAuth());

it('returns the user, the union of their role permissions and the session expiry times', function (): void {
    $user = $this->makeUser(['SUPERVISOR', 'EMPLOYEE'], ['username' => 'sup.one']);
    $this->login('sup.one', self::TEST_PASSWORD)->assertOk();
    $this->clock->advance('+2 minutes');

    $response = $this->send('GET', '/api/v1/auth/me')->assertOk();

    $expected = DB::table('iam_role_permissions as rp')
        ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
        ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
        ->whereIn('r.code', ['SUPERVISOR', 'EMPLOYEE'])->distinct()->orderBy('p.code')->pluck('p.code')->all();
    expect($response->json('data.user.id'))->toBe($user->ulid)
        ->and($response->json('data.user.type'))->toBe('user')
        ->and($response->json('data.user.username'))->toBe('sup.one')
        ->and(array_column($response->json('data.user.roles'), 'code'))->toBe(['EMPLOYEE', 'SUPERVISOR'])
        ->and($response->json('data.permissions'))->toBe($expected)
        ->and($response->json('data.session'))->toBe([
            'stage' => 'complete',
            'idle_expires_at' => '2026-12-01T00:17:00Z',
            'absolute_expires_at' => '2026-12-01T12:00:00Z',
            'reauth_until' => null,
        ])
        ->and($response->json('data.terminal'))->toBeNull()
        ->and($response->getContent())->not->toContain('password_hash');
});

it('answers 401 when signed out', function (): void {
    $this->send('GET', '/api/v1/auth/me')->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');
});
