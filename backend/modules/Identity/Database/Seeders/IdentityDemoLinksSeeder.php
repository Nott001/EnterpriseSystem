<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\DemoActor;
use RuntimeException;

/**
 * Links the demo accounts to demo employees (ADR 040 item 3: only accounts linked to an employee may operate a
 * POS terminal). POS accounts first, so the cashiers and supervisors always get one; then the rest while
 * unlinked active employees remain. Run after EmployeesDemoSeeder and before the catalog's terminal assignments.
 * Idempotent: linked accounts and employees are skipped.
 */
final class IdentityDemoLinksSeeder extends Seeder
{
    /** POS operators, linked first. */
    public const POS_ACCOUNTS = ['demo.cashier1', 'demo.cashier2', 'demo.cashier3', 'demo.cashier4', 'demo.cashier5', 'demo.supervisor', 'demo.supervisor2'];

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        $order = [...self::POS_ACCOUNTS, ...array_diff(array_keys(IdentityDemoSeeder::USERS), self::POS_ACCOUNTS)];
        $accounts = DB::table('iam_users')->whereIn('username', $order)->whereNull('employee_ulid')
            ->pluck('id', 'username')->all();
        $free = DB::table('hr_employees')->where('status', 'active')
            ->whereNotIn('ulid', DB::table('iam_users')->whereNotNull('employee_ulid')->select('employee_ulid'))
            ->orderBy('id')->pluck('ulid')->all();
        foreach ($order as $username) {
            if (! isset($accounts[$username]) || $free === []) {
                continue;
            }
            DB::table('iam_users')->where('id', $accounts[$username])->update([
                'employee_ulid' => array_shift($free),
                'version' => DB::raw('version + 1'),
                'updated_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);
        }
    }
}
