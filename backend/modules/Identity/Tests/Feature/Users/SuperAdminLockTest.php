<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Users\SuperAdminGuard;
use Modules\Identity\Tests\Feature\Users\Support\Fixtures;
use Modules\Identity\Tests\Feature\Users\Support\RecordingPasswordResetLinks;
use Tests\Support\SignsIn;

// AC-06 under concurrency: every change that can alter the number of active Super Admins counts them while
// holding one MySQL named lock, so two requests (or a request and the CLI) cannot both pass the check.
// A second connection plays the other request by holding the lock.

uses(SignsIn::class);

beforeEach(function (): void {
    RecordingPasswordResetLinks::install();
    $this->app->bind(SuperAdminGuard::class, fn ($app) => $app->build(SuperAdminGuard::class, ['waitSeconds' => 1]));
    $default = (string) config('database.default');
    config(['database.connections.other_request' => config("database.connections.{$default}")]);
    $acquired = DB::connection('other_request')->selectOne('SELECT GET_LOCK(?, 5) AS a', [SuperAdminGuard::lockName()]);
    expect((int) $acquired->a)->toBe(1);
});

afterEach(function (): void {
    DB::connection('other_request')->selectOne('SELECT RELEASE_LOCK(?) AS r', [SuperAdminGuard::lockName()]);
    DB::purge('other_request');
});

it('makes administrator changes wait for the lock and answer 409 when it stays taken', function (): void {
    $this->signInAs(['SUPER_ADMIN']);
    $this->satisfyReauth();
    $candidate = $this->makeUser(['EMPLOYEE']);
    $disabled = $this->makeUser(['SUPER_ADMIN'], ['status' => 'disabled']);

    $this->putJson('/api/v1/users/'.$candidate->ulid.'/roles', ['roles' => ['SUPER_ADMIN'], 'reason' => 'Cover'])
        ->assertStatus(409)->assertJsonPath('code', 'CONCURRENT_UPDATE');
    $this->postJson('/api/v1/users', Fixtures::newUserBody(['roles' => ['SUPER_ADMIN'], 'reason' => 'Cover']))
        ->assertStatus(409)->assertJsonPath('code', 'CONCURRENT_UPDATE');
    $this->postJson('/api/v1/users/'.$disabled->ulid.'/enable')
        ->assertStatus(409)->assertJsonPath('code', 'CONCURRENT_UPDATE');
});

it('makes iam:create-super-admin wait for the same lock', function (): void {
    $this->artisan('iam:create-super-admin', ['--username' => 'cli.root', '--email' => 'cli.root@example.test', '--display-name' => 'CLI Root'])
        ->expectsOutputToContain('Another account change is in progress')
        ->assertFailed();

    expect(DB::table('iam_users')->where('username', 'cli.root')->exists())->toBeFalse();
});
