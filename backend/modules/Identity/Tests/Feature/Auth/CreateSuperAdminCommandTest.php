<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:AUTH-08');

it('creates a Super Admin with a forced password change and prints a strong one-time password once', function (): void {
    $exit = Artisan::call('iam:create-super-admin', [
        '--username' => ' Root.Admin ', '--email' => 'root@example.test', '--display-name' => 'Break Glass', '--no-interaction' => true,
    ]);
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and(substr_count($output, 'One-time password: '))->toBe(1);
    preg_match('/One-time password: (\S+)/', $output, $m);
    $password = $m[1] ?? '';
    $user = app(UserRepository::class)->findByUsername('root.admin');
    expect($user)->not->toBeNull()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->email())->toBe('root@example.test')
        ->and($user->display_name)->toBe('Break Glass')
        ->and(array_map(fn ($r) => $r->code, app(RoleRepository::class)->rolesOf($user->id)))->toBe(['SUPER_ADMIN'])
        ->and(mb_strlen($password))->toBeGreaterThanOrEqual(16)
        ->and(Hash::check($password, $user->password_hash))->toBeTrue()
        ->and(app(PasswordPolicy::class)->violations($password, new PasswordContext('root.admin', 'root@example.test', 'Break Glass')))->toBe([]);
    $audit = DB::table('aud_logs')->where('action', 'user.created')->first();
    expect($audit?->subject_ulid)->toBe($user->ulid)
        ->and((string) $audit?->changes)->not->toContain($password);
});

it('refuses a fourth Super Admin with SUPER_ADMIN_LIMIT', function (): void {
    $this->makeUser(['SUPER_ADMIN']);
    $this->makeUser(['SUPER_ADMIN']);
    $this->makeUser(['SUPER_ADMIN']);

    $exit = Artisan::call('iam:create-super-admin', ['--username' => 'fourth.admin', '--display-name' => 'Fourth', '--no-interaction' => true]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('SUPER_ADMIN_LIMIT')->not->toContain('One-time password')
        ->and(app(UserRepository::class)->findByUsername('fourth.admin'))->toBeNull();
});

it('rejects an invalid username', function (): void {
    $exit = Artisan::call('iam:create-super-admin', ['--username' => 'Bad Name', '--display-name' => 'Bad', '--no-interaction' => true]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('lowercase letters')->not->toContain('One-time password')
        ->and(DB::table('iam_users')->count())->toBe(0);
});

it('rejects a username or email that is already taken, and a bad email', function (): void {
    $this->makeUser(['ADMIN'], ['username' => 'taken.name', 'email' => 'taken@example.test']);

    expect(Artisan::call('iam:create-super-admin', ['--username' => 'taken.name', '--display-name' => 'X', '--no-interaction' => true]))->toBe(1)
        ->and(Artisan::call('iam:create-super-admin', ['--username' => 'new.name', '--email' => 'TAKEN@example.test', '--display-name' => 'X', '--no-interaction' => true]))->toBe(1)
        ->and(Artisan::call('iam:create-super-admin', ['--username' => 'new.name', '--email' => 'not-an-email', '--display-name' => 'X', '--no-interaction' => true]))->toBe(1)
        ->and(DB::table('iam_users')->count())->toBe(1);
});

it('prompts for anything missing when interactive', function (): void {
    $this->artisan('iam:create-super-admin')
        ->expectsQuestion('Username', 'asked.admin')
        ->expectsQuestion('Email (optional)', '')
        ->expectsQuestion('Display name', 'Asked Admin')
        ->expectsOutputToContain('One-time password: ')
        ->assertExitCode(0);

    expect(app(UserRepository::class)->findByUsername('asked.admin')?->email())->toBeNull();
});

it('fails without a username when not interactive', function (): void {
    expect(Artisan::call('iam:create-super-admin', ['--display-name' => 'X', '--no-interaction' => true]))->toBe(1);
});
