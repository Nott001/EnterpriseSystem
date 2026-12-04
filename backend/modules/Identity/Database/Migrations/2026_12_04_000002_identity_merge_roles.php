<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Identity: fewer roles (ADR 042). Moves accounts from the retired roles to the role that replaces them, then deletes
// the retired roles and their grants. IdentitySeeder grants the new matrix afterwards. On a fresh database there are
// no roles yet and nothing happens. Not reversible: rolling back does not split the roles again.
return new class extends Migration
{
    /** retired code => replacement code */
    private const MERGES = [
        'PAYROLL_OFFICER' => 'ACCOUNTING',
        'PAYROLL_APPROVER' => 'ACCOUNTING',
        'IT_ADMIN' => 'ADMIN',
        'AUDITOR' => 'ADMIN',
        'DPO' => 'ADMIN',
        // Not ADMIN: that would grant a privileged role without anyone deciding to.
        'SUPERVISOR' => 'CASHIER',
    ];

    /** code => [name, is_privileged, requires_mfa], for replacements that may not exist yet. */
    private const NEW_ROLES = [
        'ACCOUNTING' => ['Accounting', true, true],
        'ADMIN' => ['Administrator', true, true],
        'CASHIER' => ['Cashier', false, false],
    ];

    public function up(): void
    {
        $retired = DB::table('iam_roles')->whereIn('code', array_keys(self::MERGES))->pluck('id', 'code');
        if ($retired->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($retired): void {
            foreach ($retired as $code => $retiredId) {
                $replacement = self::MERGES[$code];
                $replacementId = DB::table('iam_roles')->where('code', $replacement)->value('id');
                if ($replacementId === null) {
                    [$name, $privileged, $mfa] = self::NEW_ROLES[$replacement];
                    $replacementId = DB::table('iam_roles')->insertGetId(
                        ['code' => $replacement, 'name' => $name, 'is_privileged' => $privileged, 'requires_mfa' => $mfa],
                    );
                }

                $grants = DB::table('iam_user_roles')->where('role_id', $retiredId)->get();
                foreach ($grants as $grant) {
                    DB::table('iam_user_roles')->insertOrIgnore([
                        'user_id' => $grant->user_id,
                        'role_id' => $replacementId,
                        'granted_by' => $grant->granted_by,
                        'granted_at' => $grant->granted_at,
                        'reason' => "Role {$code} merged into {$replacement} (ADR 042)",
                    ]);
                }
                DB::table('iam_user_roles')->where('role_id', $retiredId)->delete();
                DB::table('iam_role_permissions')->where('role_id', $retiredId)->delete();
                DB::table('iam_roles')->where('id', $retiredId)->delete();
            }

            $setting = DB::table('sys_settings')->where('group', 'security')->where('key', 'mfa_extra_roles')->first();
            if ($setting !== null) {
                /** @var list<string> $roles */
                $roles = json_decode((string) $setting->value, true) ?: [];
                $kept = array_values(array_diff($roles, array_keys(self::MERGES)));
                if ($kept !== $roles) {
                    DB::table('sys_settings')->where('id', $setting->id)->update([
                        'value' => json_encode($kept), 'version' => $setting->version + 1,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Not reversible (ADR 042): the merged accounts cannot be split again.
    }
};
