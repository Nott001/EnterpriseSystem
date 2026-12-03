<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Schema lint (01b §10). Reads information_schema and reports every rule violation.
 * Later specs' tables are covered automatically.
 */
final class SchemaLinter
{
    public const NO_PRIMARY_KEY = 'NO_PRIMARY_KEY';

    public const BAD_PREFIX = 'BAD_PREFIX';

    public const FORBIDDEN_TYPE = 'FORBIDDEN_TYPE';

    public const BAD_CHARSET = 'BAD_CHARSET';

    public const CENTAVOS_NOT_BIGINT = 'CENTAVOS_NOT_BIGINT';

    public const PPM_NOT_INT_UNSIGNED = 'PPM_NOT_INT_UNSIGNED';

    public const ULID_NOT_CHAR26_ASCII_BIN = 'ULID_NOT_CHAR26_ASCII_BIN';

    public const FK_NOT_INDEXED = 'FK_NOT_INDEXED';

    public const CROSS_MODULE_FK = 'CROSS_MODULE_FK';

    public const PCI_PAYMENTS_COLUMN = 'PCI_PAYMENTS_COLUMN';

    public const FORBIDDEN_COLUMN_NAME = 'FORBIDDEN_COLUMN_NAME';

    public const ENC_INDEXED = 'ENC_INDEXED';

    public const FRAMEWORK_TABLES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations'];

    public const MODULE_PREFIXES = ['iam_', 'aud_', 'sys_', 'hr_', 'cat_', 'pos_', 'pay_', 'rpt_', 'prv_'];

    /** Reference data written only by seeders as app_migrator; app_rw may read it but never change it (AC-02). */
    public const REFERENCE_TABLES = ['iam_roles', 'iam_permissions', 'iam_role_permissions'];

    /** Business records that are disabled, never deleted (01b rule 3): app_rw may UPDATE but not DELETE. */
    public const NO_DELETE_TABLES = ['iam_users', 'hr_departments', 'hr_positions', 'hr_employee_sequences', 'hr_employees',
        'cat_products', 'cat_discount_types', 'cat_profiles', 'cat_terminals', 'rpt_access_reviews', 'rpt_access_review_items',
        // prv_dsars is not here: closed requests are deleted by the retention job after five years (ADR 037 item 13).
        'prv_retention_rules', 'prv_legal_holds', 'prv_consents', 'prv_incidents'];

    /** Rows are inserted and later purged, never edited (iam_login_attempts: 90-day retention). */
    public const PURGE_ONLY_TABLES = ['iam_login_attempts'];

    /**
     * Rows written once and never changed or deleted by app_rw: published notices and acknowledgments (spec 06, ADR 026);
     * the POS cash ledger, counts, readings, payments, refunds and line modifiers (spec 09, ADR 030 build decisions);
     * published payslips (spec 10, ADR 034).
     */
    public const WRITE_ONCE_TABLES = [
        'sys_privacy_notices', 'prv_acknowledgments',
        'pos_cash_movements', 'pos_cash_counts', 'pos_readings', 'pos_sale_line_modifiers', 'pos_payments', 'pos_refunds', 'pos_refund_lines',
        'pay_payslips', 'prv_dsar_attachments',
    ];

    public const APPEND_ONLY_TABLES = [
        'aud_logs', 'cat_profile_versions', 'pay_loan_ledger', 'prv_disposal_log', 'prv_dsar_events', 'prv_incident_events',
    ];

    /** PCI-01: the only columns pos_payments may ever have. */
    public const POS_PAYMENTS_COLUMNS = ['id', 'sale_id', 'method', 'amount_centavos', 'provider', 'reference_no', 'card_brand', 'card_last4'];

    private const FORBIDDEN_TYPES = ['float', 'double', 'decimal', 'enum', 'set', 'timestamp'];

    /**
     * @return list<SchemaViolation>
     */
    public static function lint(string $schema, string $connection = 'migrator'): array
    {
        $db = DB::connection($connection);
        $violations = [];

        $tables = array_map(fn ($r) => $r->name, $db->select(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
            [$schema],
        ));

        $withPk = array_map(fn ($r) => $r->name, $db->select(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND CONSTRAINT_TYPE = 'PRIMARY KEY'",
            [$schema],
        ));

        foreach ($tables as $table) {
            if (! in_array($table, $withPk, true)) {
                $violations[] = new SchemaViolation($table, '', self::NO_PRIMARY_KEY);
            }
            if (! in_array($table, self::FRAMEWORK_TABLES, true) && self::prefixOf($table) === null) {
                $violations[] = new SchemaViolation($table, '', self::BAD_PREFIX);
            }
        }

        $columns = $db->select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS dt, COLUMN_TYPE AS ct, CHARACTER_SET_NAME AS cs, COLLATION_NAME AS co
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION',
            [$schema],
        );

        foreach ($columns as $col) {
            $t = (string) $col->t;
            $c = (string) $col->c;
            $dataType = strtolower((string) $col->dt);
            $columnType = strtolower((string) $col->ct);

            if (in_array($dataType, self::FORBIDDEN_TYPES, true)) {
                $violations[] = new SchemaViolation($t, $c, self::FORBIDDEN_TYPE, $columnType);
            }
            if ($col->cs !== null && ! in_array($col->cs, ['utf8mb4', 'ascii'], true)) {
                $violations[] = new SchemaViolation($t, $c, self::BAD_CHARSET, (string) $col->cs);
            }
            if (str_ends_with($c, '_centavos') && $dataType !== 'bigint') {
                $violations[] = new SchemaViolation($t, $c, self::CENTAVOS_NOT_BIGINT, $columnType);
            }
            if (str_ends_with($c, '_ppm') && $columnType !== 'int unsigned') {
                $violations[] = new SchemaViolation($t, $c, self::PPM_NOT_INT_UNSIGNED, $columnType);
            }
            if (($c === 'ulid' || str_ends_with($c, '_ulid')) && ($columnType !== 'char(26)' || $col->co !== 'ascii_bin')) {
                $violations[] = new SchemaViolation($t, $c, self::ULID_NOT_CHAR26_ASCII_BIN, "{$columnType} {$col->co}");
            }
            if (self::isForbiddenName($c) && ! self::isPasswordFlag($c, $columnType)) {
                $violations[] = new SchemaViolation($t, $c, self::FORBIDDEN_COLUMN_NAME);
            }
            if ($t === 'pos_payments' && ! in_array($c, self::POS_PAYMENTS_COLUMNS, true)) {
                $violations[] = new SchemaViolation($t, $c, self::PCI_PAYMENTS_COLUMN);
            }
        }

        $indexed = $db->select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, SEQ_IN_INDEX AS seq FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ?',
            [$schema],
        );
        $leading = [];
        foreach ($indexed as $ix) {
            if ((int) $ix->seq === 1) {
                $leading["{$ix->t}.{$ix->c}"] = true;
            }
            if (str_ends_with((string) $ix->c, '_enc')) {
                $violations[] = new SchemaViolation((string) $ix->t, (string) $ix->c, self::ENC_INDEXED);
            }
        }

        $foreignKeys = $db->select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$schema],
        );
        foreach ($foreignKeys as $fk) {
            if (! isset($leading["{$fk->t}.{$fk->c}"])) {
                $violations[] = new SchemaViolation((string) $fk->t, (string) $fk->c, self::FK_NOT_INDEXED);
            }
            if (self::prefixOf((string) $fk->t) !== self::prefixOf((string) $fk->rt)) {
                $violations[] = new SchemaViolation((string) $fk->t, (string) $fk->c, self::CROSS_MODULE_FK, "references {$fk->rt}");
            }
        }

        return array_values(array_unique($violations, SORT_REGULAR));
    }

    private static function prefixOf(string $table): ?string
    {
        foreach (self::MODULE_PREFIXES as $prefix) {
            if (str_starts_with($table, $prefix)) {
                return $prefix;
            }
        }

        return null;
    }

    /**
     * 01b §6.2 defines iam_users.must_change_password (BOOL). A 0/1 flag cannot hold a password, so this one
     * name is allowed when its type is tinyint(1); any other type still fails.
     */
    private static function isPasswordFlag(string $column, string $columnType): bool
    {
        return $column === 'must_change_password' && $columnType === 'tinyint(1)';
    }

    /**
     * 01b §10: *card_number*, *pan*, *cvv*, *password* (other than password_hash).
     * "pan" is matched as a whole word segment so names like company_name stay legal.
     */
    private static function isForbiddenName(string $column): bool
    {
        $name = strtolower($column);
        if ($name === 'password_hash') {
            return false;
        }

        return str_contains($name, 'card_number')
            || str_contains($name, 'cvv')
            || str_contains($name, 'password')
            || preg_match('/(^|_)pan(_|$)/', $name) === 1;
    }
}
