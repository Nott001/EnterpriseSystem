<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Audit\Tests\Support\AuditDatabase;
use Modules\Identity\Contracts\UserAccounts;
use Modules\Identity\Database\Seeders\IdentitySeeder;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\TransactionManager;

pest()->group('control:OPS-03');

// OPS-03: disabling the account of a separated employee joins the caller's transaction.
// Runs without the RefreshDatabase wrapper so that commit and rollback are real.

const OPS03_EMPLOYEE = '01JD5Z8Q3N4M6P7R8S9T0V1W2Y';

beforeEach(function (): void {
    AuditDatabase::prepare();
    expect(Artisan::call('db:seed', ['--database' => 'migrator', '--class' => IdentitySeeder::class, '--force' => true]))->toBe(0);
    $this->user = app(UserRepository::class)->create('ops.three', 'Ops Three', null, Hash::make('a long enough password'), mustChangePassword: false);
    DB::table('iam_users')->where('id', $this->user->id)->update(['employee_ulid' => OPS03_EMPLOYEE]);
    DB::table('sessions')->insert(['id' => str_repeat('s', 40), 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => 1]);
});

afterEach(function (): void {
    $migrator = DB::connection('migrator');
    $migrator->table('sessions')->where('user_id', $this->user->id)->delete();
    $migrator->table('iam_users')->where('id', $this->user->id)->delete();
    AuditDatabase::reset();
});

it('leaves the account active when the caller rolls back', function (): void {
    expect(fn () => app(TransactionManager::class)->run(function (): void {
        app(UserAccounts::class)->disableForEmployee(OPS03_EMPLOYEE, 'Separated');

        throw new RuntimeException('employee update failed');
    }))->toThrow(RuntimeException::class);

    expect($this->user->refresh()->status)->toBe(UserRecord::STATUS_ACTIVE)
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(1)
        ->and(DB::table('aud_logs')->where('action', 'user.disabled')->count())->toBe(0);
});

it('disables the account and deletes its sessions when the caller commits', function (): void {
    app(TransactionManager::class)->run(fn () => app(UserAccounts::class)->disableForEmployee(OPS03_EMPLOYEE, 'Separated'));

    expect($this->user->refresh()->status)->toBe(UserRecord::STATUS_DISABLED)
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(0)
        ->and(DB::table('aud_logs')->where('action', 'user.disabled')->where('subject_ulid', $this->user->ulid)->value('reason'))->toBe('Separated');
});

it('does nothing when no account is linked to the employee', function (): void {
    app(UserAccounts::class)->disableForEmployee('01JD5Z8Q3N4M6P7R8S9T0V1W2Z', 'Separated');

    expect($this->user->refresh()->status)->toBe(UserRecord::STATUS_ACTIVE);
});

it('reports the linked account with its username and status, and leaves out employees without one', function (): void {
    $accounts = app(UserAccounts::class)->linkedAccounts([OPS03_EMPLOYEE, '01JD5Z8Q3N4M6P7R8S9T0V1W2Z']);

    expect(array_keys($accounts))->toBe([OPS03_EMPLOYEE])
        ->and($accounts[OPS03_EMPLOYEE]->username)->toBe('ops.three')
        ->and($accounts[OPS03_EMPLOYEE]->userUlid)->toBe($this->user->ulid)
        ->and($accounts[OPS03_EMPLOYEE]->active)->toBeTrue()
        ->and(app(UserAccounts::class)->linkedAccounts([]))->toBe([]);

    app(UserAccounts::class)->disableForEmployee(OPS03_EMPLOYEE, 'Separated');

    expect(app(UserAccounts::class)->linkedAccounts([OPS03_EMPLOYEE])[OPS03_EMPLOYEE]->active)->toBeFalse();
});
