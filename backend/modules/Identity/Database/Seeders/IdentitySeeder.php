<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Roles, permissions and the permission matrix (spec 05 §2, ADR 019). Idempotent; creates no users (AUTH-08).
 * Runs as app_migrator (`db:seed --database=migrator`): app_rw cannot change reference tables (AC-02).
 *
 * Later specs add their own permissions in their own seeders; this seeder only inserts missing grants and
 * never removes grants it doesn't know about.
 *
 * Matrix cells marked "R" (read-only) on a `.manage` row are NOT granted here: holding `settings.manage`
 * would let an Auditor change settings. Read access arrives with the read permission of the spec that builds
 * that module (ADR 019).
 */
final class IdentitySeeder extends Seeder
{
    /** code => [name, is_privileged, requires_mfa] (AUTH-05, ADR 019). */
    public const ROLES = [
        'SUPER_ADMIN' => ['Super Admin', true, true],
        'ADMIN' => ['Administrator', true, true],
        'HR' => ['HR Officer', false, true],
        'PAYROLL_OFFICER' => ['Payroll Officer', false, true],
        'PAYROLL_APPROVER' => ['Payroll Approver', true, true],
        'SUPERVISOR' => ['Store Supervisor', false, false],
        'CASHIER' => ['Cashier', false, false],
        'IT_ADMIN' => ['IT Admin', true, true],
        'AUDITOR' => ['Auditor', true, true],
        'EMPLOYEE' => ['Employee', false, false],
        'DPO' => ['Data Protection Officer', true, true],
    ];

    /** code => [module, description, roles granted]. */
    public const PERMISSIONS = [
        'dashboard.view' => ['reporting', 'View the dashboard', ['SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'SUPERVISOR', 'IT_ADMIN', 'AUDITOR', 'DPO']],
        'users.read' => ['identity', 'View user accounts', ['SUPER_ADMIN', 'ADMIN', 'IT_ADMIN', 'AUDITOR']],
        'users.manage' => ['identity', 'Create, edit and disable user accounts; reset MFA and passwords; assign non-privileged roles', ['SUPER_ADMIN', 'IT_ADMIN']],
        'users.grant_privileged' => ['identity', 'Grant privileged roles', ['SUPER_ADMIN']],
        'users.view_as' => ['identity', 'View the app as a non-privileged user, read-only, with personal data masked (ADR 040)', ['SUPER_ADMIN', 'ADMIN']],
        'settings.read' => ['settings', 'View system settings', ['SUPER_ADMIN', 'ADMIN', 'AUDITOR']],
        'settings.manage' => ['settings', 'Change system settings', ['SUPER_ADMIN', 'ADMIN']],
        'audit.read' => ['audit', 'View the audit trail', ['SUPER_ADMIN', 'AUDITOR']],
        'employees.read_directory' => ['employees', 'View the employee directory: names and employee numbers', ['SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'IT_ADMIN', 'AUDITOR']],
        'employees.read' => ['employees', 'View employee records', ['SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'AUDITOR']],
        'employees.read_sensitive' => ['employees', 'Reveal sensitive employee fields', ['SUPER_ADMIN', 'HR']],
        'employees.read_pay_ids' => ['employees', 'Reveal employee government IDs and bank account', ['PAYROLL_OFFICER']],
        'employees.manage' => ['employees', 'Create and update employee records', ['SUPER_ADMIN', 'HR']],
        'catalog.read' => ['catalog', 'View the POS catalog, profiles and terminals', ['SUPER_ADMIN', 'ADMIN', 'AUDITOR']],
        'catalog.manage' => ['catalog', 'Manage the POS catalog', ['SUPER_ADMIN', 'ADMIN']],
        'pos.sell' => ['sales', 'Sell on a POS terminal', ['SUPERVISOR', 'CASHIER']],
        'pos.authorize' => ['sales', 'Authorize voids, refunds and overrides', ['SUPERVISOR']],
        'payroll.prepare' => ['payroll', 'Prepare pay runs', ['SUPER_ADMIN', 'PAYROLL_OFFICER']],
        'payroll.approve' => ['payroll', 'Approve pay runs', ['SUPER_ADMIN', 'PAYROLL_APPROVER']],
        'payroll.rules.manage' => ['payroll', 'Manage payroll rule sets', ['SUPER_ADMIN', 'PAYROLL_APPROVER']],
        'reports.sales' => ['reporting', 'View sales reports', ['SUPER_ADMIN', 'ADMIN', 'SUPERVISOR', 'AUDITOR']],
        'reports.payroll' => ['reporting', 'View payroll reports', ['SUPER_ADMIN', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'AUDITOR']],
        'reports.employees' => ['reporting', 'View employee reports', ['SUPER_ADMIN', 'ADMIN', 'HR', 'AUDITOR']],
        'reports.sales_all' => ['reporting', 'View sales reports for every terminal, not only assigned ones', ['SUPER_ADMIN', 'ADMIN', 'AUDITOR']],
        'sales.read_discount_references' => ['sales', 'Export senior and PWD discount reference numbers', ['SUPER_ADMIN', 'ADMIN', 'AUDITOR']],
        'privacy.manage' => ['privacy', 'Manage privacy operations', ['SUPER_ADMIN', 'DPO']],
        'privacy.incidents.read' => ['privacy', 'Read the incident and breach register', ['SUPER_ADMIN', 'DPO', 'AUDITOR']],
        'self.payslips' => ['payroll', 'View own payslips', self::ALL_ROLES],
        'self.profile' => ['identity', 'Manage own profile, password, MFA and sessions', self::ALL_ROLES],
    ];

    private const ALL_ROLES = [
        'SUPER_ADMIN', 'ADMIN', 'HR', 'PAYROLL_OFFICER', 'PAYROLL_APPROVER', 'SUPERVISOR',
        'CASHIER', 'IT_ADMIN', 'AUDITOR', 'EMPLOYEE', 'DPO',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (self::ROLES as $code => [$name, $privileged, $mfa]) {
                DB::table('iam_roles')->updateOrInsert(
                    ['code' => $code],
                    ['name' => $name, 'is_privileged' => $privileged, 'requires_mfa' => $mfa],
                );
            }
            foreach (self::PERMISSIONS as $code => [$module, $description]) {
                DB::table('iam_permissions')->updateOrInsert(['code' => $code], ['module' => $module, 'description' => $description]);
            }

            $roleIds = DB::table('iam_roles')->pluck('id', 'code');
            $permissionIds = DB::table('iam_permissions')->pluck('id', 'code');
            $grants = [];
            foreach (self::PERMISSIONS as $code => [, , $roles]) {
                foreach ($roles as $role) {
                    $grants[] = ['role_id' => $roleIds[$role], 'permission_id' => $permissionIds[$code]];
                }
            }
            DB::table('iam_role_permissions')->insertOrIgnore($grants);
        });
    }
}
