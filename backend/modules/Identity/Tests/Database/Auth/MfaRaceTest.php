<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Mfa\Totp;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Tests\Database\Auth\AuthRaceSupport;
use Tests\Support\SignsIn;

// Review Focus 2: the same TOTP code submitted twice in parallel succeeds once.

uses(SignsIn::class);

beforeEach(fn () => AuthRaceSupport::prepare());
afterEach(fn () => AuthRaceSupport::clean());

it('accepts a code once when two verifications race', function (): void {
    $secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    $user = $this->makeUser([], ['username' => 'race.mfa']);
    app(MfaRepository::class)->saveSecret($user->id, $secret);
    DB::table('iam_mfa')->where('user_id', $user->id)->update(['confirmed_at' => '2026-11-30 00:00:00.000000']);
    $code = (new Totp)->codeAt($secret, intdiv((new DateTimeImmutable(AuthRaceSupport::NOW))->getTimestamp(), Totp::PERIOD));

    $results = AuthRaceSupport::runTwice(['identity:test-mfa', (string) $user->id, $code]);

    foreach ($results as $r) {
        expect($r['exit'])->toBe(0, $r['err'].$r['out']);
    }
    $outs = array_column($results, 'out');
    sort($outs);
    expect($outs)->toBe(['AUTH_MFA_INVALID', 'ok']);
    $migrator = DB::connection('migrator');
    expect($migrator->table('aud_logs')->where('action', 'auth.mfa_verified')->pluck('outcome')->sort()->values()->all())->toBe(['failed', 'success']);
});
