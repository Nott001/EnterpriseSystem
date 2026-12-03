<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\LoginAttemptRepository;
use Modules\Identity\Tests\Database\Auth\AuthRaceSupport;
use Tests\Support\SignsIn;

// Review Focus 1: the 5th and 6th wrong passwords racing must lock exactly once, for exactly 15 minutes.

uses(SignsIn::class);

pest()->group('control:AUTH-04');

beforeEach(fn () => AuthRaceSupport::prepare());
afterEach(fn () => AuthRaceSupport::clean());

it('locks exactly once when two wrong passwords race past the threshold', function (): void {
    $user = $this->makeUser([], ['username' => 'race.user']);
    $now = new DateTimeImmutable(AuthRaceSupport::NOW);
    $attempts = app(LoginAttemptRepository::class);
    for ($i = 1; $i <= 4; $i++) {
        $attempts->record(LoginAttemptRepository::usernameHash('race.user'), '10.0.0.1', false, $now->modify("-{$i} minutes"));
    }
    DB::table('iam_users')->where('id', $user->id)->update(['failed_attempts' => 4]);

    $results = AuthRaceSupport::runTwice(['identity:test-login', 'race.user', 'wrong password here']);

    foreach ($results as $r) {
        expect($r['exit'])->toBe(0, $r['err'].$r['out'])->and($r['out'])->toBe('AUTH_INVALID_CREDENTIALS');
    }
    $migrator = DB::connection('migrator');
    $row = $migrator->table('iam_users')->where('id', $user->id)->first();
    expect($migrator->table('aud_logs')->where('action', 'auth.locked')->count())->toBe(1)
        ->and(substr((string) $row->locked_until, 0, 19))->toBe('2026-12-01 00:15:00')
        ->and((int) $row->failed_attempts)->toBe(5)
        ->and($migrator->table('aud_logs')->where('action', 'auth.login')->where('outcome', 'failed')->count())->toBe(2);
});
