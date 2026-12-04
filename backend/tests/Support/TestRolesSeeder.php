<?php

declare(strict_types=1);

namespace Tests\Support;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The test database's seeder: the real reference data, then test-only roles (ADR 042).
 *
 * ADR 042 folded the IT Admin, Auditor, DPO, Payroll Officer, Payroll Approver and Store Supervisor roles into
 * Administrator, Accounting and Cashier. The code still checks the fine-grained permissions those roles held (read
 * settings without changing them, prepare a pay run without approving it, read sales for assigned terminals only),
 * so the tests keep those permission sets as roles that exist only in the test database. Every code starts with
 * TEST_ and none of them is ever seeded outside the tests.
 */
final class TestRolesSeeder extends Seeder
{
    public const PREFIX = 'TEST_';

    private const SELF = ['self.payslips', 'self.profile'];

    /** code => [name, is_privileged, requires_mfa, permissions] */
    public const ROLES = [
        'TEST_AUDITOR' => ['Test Auditor (read-only)', true, true, [
            'dashboard.view', 'users.read', 'settings.read', 'audit.read', 'employees.read_directory', 'employees.read',
            'catalog.read', 'reports.sales', 'reports.payroll', 'reports.employees', 'reports.sales_all',
            'sales.read_discount_references', 'privacy.incidents.read',
        ]],
        'TEST_IT_ADMIN' => ['Test IT Admin', true, true, ['dashboard.view', 'users.read', 'users.manage', 'employees.read_directory']],
        'TEST_DPO' => ['Test DPO', true, true, ['dashboard.view', 'privacy.manage', 'privacy.incidents.read']],
        'TEST_PAYROLL_OFFICER' => ['Test Payroll Officer', false, true, [
            'dashboard.view', 'employees.read_directory', 'employees.read', 'employees.read_pay_ids', 'payroll.prepare', 'reports.payroll',
        ]],
        'TEST_PAYROLL_APPROVER' => ['Test Payroll Approver', true, true, [
            'dashboard.view', 'employees.read_directory', 'employees.read', 'payroll.approve', 'payroll.rules.manage', 'reports.payroll',
        ]],
        'TEST_SUPERVISOR' => ['Test Store Supervisor', false, false, ['dashboard.view', 'pos.sell', 'pos.authorize', 'reports.sales']],
    ];

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        DB::transaction(function (): void {
            $permissionIds = DB::table('iam_permissions')->pluck('id', 'code');
            foreach (self::ROLES as $code => [$name, $privileged, $mfa, $permissions]) {
                DB::table('iam_roles')->updateOrInsert(['code' => $code], ['name' => $name, 'is_privileged' => $privileged, 'requires_mfa' => $mfa]);
                $roleId = DB::table('iam_roles')->where('code', $code)->value('id');
                DB::table('iam_role_permissions')->insertOrIgnore(array_map(
                    fn (string $permission) => ['role_id' => $roleId, 'permission_id' => $permissionIds[$permission]],
                    [...$permissions, ...self::SELF],
                ));
            }
        });
    }
}
