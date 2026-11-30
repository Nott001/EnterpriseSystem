<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('finds a user by email whatever the case and spacing', function (): void {
    $user = $this->makeUser(['ADMIN'], ['email' => 'ana@example.test']);

    expect(app(UserRepository::class)->findByEmail(' ANA@EXAMPLE.TEST ')?->ulid)->toBe($user->ulid);
});

it('stores the email encrypted with a blind index, never in clear text', function (): void {
    $user = $this->makeUser(['ADMIN'], ['email' => 'ana@example.test']);
    $row = DB::table('iam_users')->where('id', $user->id)->first();

    expect($row->email_enc)->not->toContain('ana@example.test')
        ->and($row->email_bidx)->toMatch('/^[0-9a-f]{64}$/')
        ->and($user->email())->toBe('ana@example.test');
});

it('finds a user by username whatever the case and spacing', function (): void {
    $user = $this->makeUser(['ADMIN'], ['username' => 'ana.cruz']);

    expect(app(UserRepository::class)->findByUsername(' Ana.Cruz ')?->ulid)->toBe($user->ulid);
});

it('counts active Super Admins', function (): void {
    $this->makeUser(['SUPER_ADMIN']);
    $this->makeUser(['SUPER_ADMIN'], ['status' => 'disabled']);
    $this->makeUser(['ADMIN']);

    expect(app(UserRepository::class)->activeSuperAdminCount())->toBe(1);
});

it('marks a TOTP step used exactly once', function (): void {
    $user = $this->makeUser(['ADMIN']);
    $mfa = app(MfaRepository::class);
    $mfa->saveSecret($user->id, 'JBSWY3DPEHPK3PXP');

    expect($mfa->markStepUsed($user->id, 100))->toBeTrue()
        ->and($mfa->markStepUsed($user->id, 100))->toBeFalse()
        ->and($mfa->markStepUsed($user->id, 99))->toBeFalse()
        ->and($mfa->markStepUsed($user->id, 101))->toBeTrue();
});

it('keeps the MFA secret encrypted at rest', function (): void {
    $user = $this->makeUser(['ADMIN']);
    app(MfaRepository::class)->saveSecret($user->id, 'JBSWY3DPEHPK3PXP');

    expect(DB::table('iam_mfa')->where('user_id', $user->id)->value('secret_enc'))->not->toContain('JBSWY3DPEHPK3PXP')
        ->and(app(MfaRepository::class)->get($user->id)?->secret)->toBe('JBSWY3DPEHPK3PXP');
});

it('accepts each recovery code once, as typed by a person', function (): void {
    $user = $this->makeUser(['ADMIN']);
    $mfa = app(MfaRepository::class);
    $mfa->replaceRecoveryCodes($user->id, ['ABCDE-FGHJK', 'MNPQR-STUVW']);

    expect(DB::table('iam_recovery_codes')->where('user_id', $user->id)->pluck('code_hash')->implode(','))->not->toContain('ABCDE')
        ->and($mfa->useRecoveryCode($user->id, 'abcde fghjk'))->toBeTrue()
        ->and($mfa->useRecoveryCode($user->id, 'ABCDE-FGHJK'))->toBeFalse()
        ->and($mfa->remainingRecoveryCodes($user->id))->toBe(1);
});

it('lists sessions by a public ID that is never the session ID', function (): void {
    $user = $this->makeUser(['ADMIN']);
    DB::table('sessions')->insert([
        ['id' => 'session-one-0123456789abcdef0123456789', 'user_id' => $user->id, 'ip_address' => '192.0.2.10', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => 1_800_000_000],
        ['id' => 'session-two-0123456789abcdef0123456789', 'user_id' => $user->id, 'ip_address' => '192.0.2.11', 'user_agent' => 'Safari', 'payload' => '', 'last_activity' => 1_800_000_100],
    ]);
    $repo = app(SessionRepository::class);
    $sessions = $repo->listForUser($user->id);

    expect($sessions)->toHaveCount(2)
        ->and($sessions[0]->publicId)->toBe(hash('sha256', 'session-two-0123456789abcdef0123456789'))
        ->and($repo->deleteByPublicId($user->id, $sessions[1]->publicId))->toBeTrue()
        ->and($repo->deleteByPublicId($user->id + 1, $sessions[0]->publicId))->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->toBe(['session-two-0123456789abcdef0123456789']);
});
