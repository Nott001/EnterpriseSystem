<?php

declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Database\Seeders\IdentitySeeder;

pest()->group('control:AC-02');

const ROLE_CODES = ['ACCOUNTING', 'ADMIN', 'CASHIER', 'EMPLOYEE', 'HR', 'SUPER_ADMIN'];

/** The seeded roles only: the test database also holds TEST_ roles (Tests\Support\TestRolesSeeder). */
function seededRoles(): Builder
{
    return DB::table('iam_roles')->where('code', 'not like', 'TEST\\_%');
}

/** @return list<string> */
function rolesGranted(string $permission): array
{
    return DB::table('iam_role_permissions as rp')
        ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
        ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
        ->where('p.code', $permission)
        ->where('r.code', 'not like', 'TEST\\_%')
        ->orderBy('r.code')
        ->pluck('r.code')
        ->all();
}

it('seeds the six roles and the twenty-nine permissions (ADR 042)', function (): void {
    expect(seededRoles()->orderBy('code')->pluck('code')->all())->toBe(ROLE_CODES)
        ->and(DB::table('iam_permissions')->count())->toBe(29);
});

it('grants permissions exactly as the matrix says', function (): void {
    expect(rolesGranted('users.grant_privileged'))->toBe(['SUPER_ADMIN'])
        ->and(rolesGranted('pos.authorize'))->toBe(['ADMIN'])
        ->and(rolesGranted('pos.sell'))->toBe(['CASHIER'])
        ->and(rolesGranted('users.manage'))->toBe(['ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('users.view_as'))->toBe(['ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('audit.read'))->toBe(['ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read_directory'))->toBe(['ACCOUNTING', 'ADMIN', 'HR', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read'))->toBe(['ACCOUNTING', 'ADMIN', 'HR', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read_sensitive'))->toBe(['HR', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read_pay_ids'))->toBe(['ACCOUNTING'])
        ->and(rolesGranted('payroll.prepare'))->toBe(['ACCOUNTING', 'SUPER_ADMIN'])
        ->and(rolesGranted('payroll.approve'))->toBe(['ACCOUNTING', 'SUPER_ADMIN'])
        // ADR 047: Accounting reads sales reports for every terminal.
        ->and(rolesGranted('reports.sales'))->toBe(['ACCOUNTING', 'ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('reports.sales_all'))->toBe(['ACCOUNTING', 'ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('self.profile'))->toBe(ROLE_CODES)
        ->and(rolesGranted('privacy.manage'))->toBe(['ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('privacy.incidents.read'))->toBe(['ADMIN', 'SUPER_ADMIN']);
});

it('marks privileged and MFA-required roles (ADR 019, ADR 042, AUTH-05)', function (): void {
    $privileged = seededRoles()->where('is_privileged', 1)->orderBy('code')->pluck('code')->all();
    $mfa = seededRoles()->where('requires_mfa', 1)->orderBy('code')->pluck('code')->all();

    expect($privileged)->toBe(['ACCOUNTING', 'ADMIN', 'SUPER_ADMIN'])
        ->and($mfa)->toBe(['ACCOUNTING', 'ADMIN', 'HR', 'SUPER_ADMIN']);
});

it('creates no users (AUTH-08)', function (): void {
    expect(DB::table('iam_users')->count())->toBe(0);
});

it('changes nothing when run twice', function (): void {
    $before = DB::table('iam_role_permissions')->count();

    Artisan::call('db:seed', ['--class' => IdentitySeeder::class, '--database' => 'migrator', '--force' => true]);

    expect(DB::table('iam_role_permissions')->count())->toBe($before)
        ->and(seededRoles()->count())->toBe(6);
});
