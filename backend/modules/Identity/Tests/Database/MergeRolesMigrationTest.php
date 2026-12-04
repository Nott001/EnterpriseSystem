<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Tests\Support\TestDatabase;

// ADR 042: the retired roles' accounts move to their replacement. Runs without a wrapping transaction because the
// retired roles must be inserted as app_migrator (app_rw cannot write iam_roles) and the migration runs as it too.

const MERGE_MIGRATION = __DIR__.'/../../Database/Migrations/2026_12_04_000002_identity_merge_roles.php';

beforeEach(function (): void {
    Artisan::call('migrate', ['--database' => 'migrator', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'Modules\Identity\Database\Seeders\IdentitySeeder', '--database' => 'migrator', '--force' => true]);
    Artisan::call('db:grants', ['--database' => TestDatabase::name()]);
    $this->usernames = [];
    $this->setting = DB::connection('migrator')->table('sys_settings')->where('group', 'security')->where('key', 'mfa_extra_roles')->first();
});

afterEach(function (): void {
    $migrator = DB::connection('migrator');
    $migrator->table('iam_users')->whereIn('username', $this->usernames)->delete();
    $migrator->table('iam_roles')->whereIn('code', ['PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'IT_ADMIN', 'AUDITOR', 'DPO', 'SUPERVISOR'])->delete();
    $migrator->table('sys_settings')->where('group', 'security')->where('key', 'mfa_extra_roles')->delete();
    if ($this->setting !== null) {
        $migrator->table('sys_settings')->insert((array) $this->setting);
    }
});

/** @param list<string> $roles */
function legacyUser(object $test, string $username, array $roles): int
{
    $test->usernames[] = $username;
    $user = app(UserRepository::class)->create($username, $username, null, Hash::make('correct horse battery staple'));
    $migrator = DB::connection('migrator');
    foreach ($roles as $code) {
        $roleId = $migrator->table('iam_roles')->where('code', $code)->value('id')
            ?? $migrator->table('iam_roles')->insertGetId(['code' => $code, 'name' => $code, 'is_privileged' => false, 'requires_mfa' => false]);
        $migrator->table('iam_user_roles')->insert(['user_id' => $user->id, 'role_id' => $roleId, 'granted_at' => '2026-11-30 00:00:00.000000']);
    }

    return $user->id;
}

/** @return list<string> */
function roleCodesOf(int $userId): array
{
    return DB::connection('migrator')->table('iam_user_roles as ur')->join('iam_roles as r', 'r.id', '=', 'ur.role_id')
        ->where('ur.user_id', $userId)->orderBy('r.code')->pluck('r.code')->all();
}

function runMergeMigration(): void
{
    $default = DB::getDefaultConnection();
    DB::setDefaultConnection('migrator');
    try {
        (require MERGE_MIGRATION)->up();
    } finally {
        DB::setDefaultConnection($default);
    }
}

it('moves accounts from the retired roles to their replacement and deletes the retired roles', function (): void {
    $payroll = legacyUser($this, 'merge.payroll', ['PAYROLL_OFFICER', 'PAYROLL_APPROVER']);
    $it = legacyUser($this, 'merge.it', ['IT_ADMIN', 'AUDITOR', 'DPO']);
    $supervisor = legacyUser($this, 'merge.supervisor', ['SUPERVISOR']);
    $both = legacyUser($this, 'merge.both', ['SUPERVISOR', 'CASHIER', 'HR']);
    DB::connection('migrator')->table('sys_settings')->updateOrInsert(
        ['group' => 'security', 'key' => 'mfa_extra_roles'],
        ['value' => json_encode(['SUPERVISOR', 'CASHIER']), 'version' => 3, 'updated_at' => '2026-12-01 00:00:00.000000'],
    );

    runMergeMigration();

    expect(roleCodesOf($payroll))->toBe(['ACCOUNTING'])
        ->and(roleCodesOf($it))->toBe(['ADMIN'])
        ->and(roleCodesOf($supervisor))->toBe(['CASHIER'])
        ->and(roleCodesOf($both))->toBe(['CASHIER', 'HR'])
        ->and(DB::connection('migrator')->table('iam_roles')->whereIn('code', ['PAYROLL_OFFICER', 'IT_ADMIN', 'AUDITOR', 'DPO', 'SUPERVISOR'])->count())->toBe(0);

    $setting = DB::connection('migrator')->table('sys_settings')->where('group', 'security')->where('key', 'mfa_extra_roles')->first();
    expect(json_decode((string) $setting?->value, true))->toBe(['CASHIER'])
        ->and((int) $setting?->version)->toBe(4);
});

it('does nothing when no retired role exists', function (): void {
    $before = DB::connection('migrator')->table('iam_roles')->orderBy('code')->pluck('code')->all();

    runMergeMigration();

    expect(DB::connection('migrator')->table('iam_roles')->orderBy('code')->pluck('code')->all())->toBe($before);
});
