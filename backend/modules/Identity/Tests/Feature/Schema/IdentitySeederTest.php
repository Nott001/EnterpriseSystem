<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Database\Seeders\IdentitySeeder;

pest()->group('control:AC-02');

const ROLE_CODES = [
    'ADMIN', 'AUDITOR', 'CASHIER', 'DPO', 'EMPLOYEE', 'HR', 'IT_ADMIN',
    'PAYROLL_APPROVER', 'PAYROLL_OFFICER', 'SUPERVISOR', 'SUPER_ADMIN',
];

/** @return list<string> */
function rolesGranted(string $permission): array
{
    return DB::table('iam_role_permissions as rp')
        ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
        ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
        ->where('p.code', $permission)
        ->orderBy('r.code')
        ->pluck('r.code')
        ->all();
}

it('seeds the eleven roles and the twenty-nine permissions', function (): void {
    expect(DB::table('iam_roles')->orderBy('code')->pluck('code')->all())->toBe(ROLE_CODES)
        ->and(DB::table('iam_permissions')->count())->toBe(29);
});

it('grants permissions exactly as the matrix says', function (): void {
    expect(rolesGranted('users.grant_privileged'))->toBe(['SUPER_ADMIN'])
        ->and(rolesGranted('pos.authorize'))->toBe(['SUPERVISOR'])
        ->and(rolesGranted('pos.sell'))->toBe(['CASHIER', 'SUPERVISOR'])
        ->and(rolesGranted('users.manage'))->toBe(['IT_ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('users.view_as'))->toBe(['ADMIN', 'SUPER_ADMIN'])
        ->and(rolesGranted('audit.read'))->toBe(['AUDITOR', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read_directory'))->toBe(['ADMIN', 'AUDITOR', 'HR', 'IT_ADMIN', 'PAYROLL_APPROVER', 'PAYROLL_OFFICER', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read'))->toBe(['ADMIN', 'AUDITOR', 'HR', 'PAYROLL_APPROVER', 'PAYROLL_OFFICER', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read_sensitive'))->toBe(['HR', 'SUPER_ADMIN'])
        ->and(rolesGranted('employees.read_pay_ids'))->toBe(['PAYROLL_OFFICER'])
        ->and(rolesGranted('self.profile'))->toBe(ROLE_CODES)
        ->and(rolesGranted('privacy.manage'))->toBe(['DPO', 'SUPER_ADMIN'])
        ->and(rolesGranted('privacy.incidents.read'))->toBe(['AUDITOR', 'DPO', 'SUPER_ADMIN']);
});

it('marks privileged and MFA-required roles (ADR 019, AUTH-05)', function (): void {
    $privileged = DB::table('iam_roles')->where('is_privileged', 1)->orderBy('code')->pluck('code')->all();
    $mfa = DB::table('iam_roles')->where('requires_mfa', 1)->orderBy('code')->pluck('code')->all();

    expect($privileged)->toBe(['ADMIN', 'AUDITOR', 'DPO', 'IT_ADMIN', 'PAYROLL_APPROVER', 'SUPER_ADMIN'])
        ->and($mfa)->toBe(['ADMIN', 'AUDITOR', 'DPO', 'HR', 'IT_ADMIN', 'PAYROLL_APPROVER', 'PAYROLL_OFFICER', 'SUPER_ADMIN']);
});

it('gives DPO the dashboard, the privacy permissions and self-service', function (): void {
    $dpo = DB::table('iam_role_permissions as rp')
        ->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
        ->join('iam_permissions as p', 'p.id', '=', 'rp.permission_id')
        ->where('r.code', 'DPO')->orderBy('p.code')->pluck('p.code')->all();

    expect($dpo)->toBe(['dashboard.view', 'privacy.incidents.read', 'privacy.manage', 'self.payslips', 'self.profile']);
});

it('creates no users (AUTH-08)', function (): void {
    expect(DB::table('iam_users')->count())->toBe(0);
});

it('changes nothing when run twice', function (): void {
    $before = DB::table('iam_role_permissions')->count();

    Artisan::call('db:seed', ['--class' => IdentitySeeder::class, '--database' => 'migrator', '--force' => true]);

    expect(DB::table('iam_role_permissions')->count())->toBe($before)
        ->and(DB::table('iam_roles')->count())->toBe(11);
});
