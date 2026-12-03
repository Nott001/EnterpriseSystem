<?php

declare(strict_types=1);

namespace Modules\Privacy\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Version 1 of every retention rule (ADR 036 item 13). Idempotent: a second run inserts nothing.
 * The defaults and floors are to be confirmed with the DPO or counsel; they are editable through the API.
 */
final class RetentionRulesSeeder extends Seeder
{
    /** Synthetic actor for reference data written by the migrator (no user exists at seed time). */
    public const SYSTEM_ACTOR = '01J00000000000000000000000';

    /** category => [retain_days, action, basis_note] */
    public const RULES = [
        'payroll.records' => [3650, 'anonymize', 'Payroll records: 10 years after the year of payment.'],
        'reporting.payroll_entries' => [3650, 'anonymize', 'Payroll reporting projection follows payroll records.'],
        'employees.master' => [3650, 'anonymize', 'Employee master data: 10 years after separation.'],
        'employees.block' => [1095, 'block', 'Employee data is blocked from HR screens after 3 years; disposal follows the payroll rule.'],
        'identity.accounts' => [1095, 'anonymize', 'Dormant account of a separated employee: 3 years after disabling.'],
        'sales.discount_references' => [3650, 'anonymize', 'Sales records: 10 years.'],
        'audit.logs' => [365, 'archive', 'Audit logs are archived to S3 after 1 year and kept 10 years.'],
        'audit.archive' => [3650, 'delete', 'Audit archive object lifecycle: 10 years (S3 rule, Spec 13).'],
        'identity.login_attempts' => [90, 'delete', 'Login attempts: 90 days.'],
        'identity.password_resets' => [1, 'delete', 'Expired password reset tokens: 1 day.'],
        'reporting.exports' => [1, 'delete', 'Export files: 24 hours.'],
        'shared.idempotency_keys' => [1, 'delete', 'Idempotency keys: 24 hours.'],
        'sales.authorizations' => [1, 'delete', 'POS authorizations: 1 day after expiry.'],
        'privacy.dsars' => [1825, 'delete', 'Closed DSARs and their attachments: 5 years.'],
        'privacy.incidents' => [3650, 'anonymize', 'Closed incidents: 10 years, free text cleared.'],
        'app.logs' => [90, 'delete', 'Application logs: 90 days (CloudWatch, Spec 13); listed for the inventory.'],
    ];

    public function run(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');

        foreach (self::RULES as $category => [$days, $action, $basis]) {
            $exists = DB::table('prv_retention_rules')
                ->where('category', $category)
                ->where('version', 1)
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('prv_retention_rules')->insert([
                'category' => $category,
                'retain_days' => $days,
                'action' => $action,
                'basis_note' => $basis,
                'version' => 1,
                'active' => true,
                'updated_by' => self::SYSTEM_ACTOR,
                'updated_at' => $now,
            ]);
        }
    }
}
