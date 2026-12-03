<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Privacy\Database\Seeders\RetentionRulesSeeder;
use Tests\Support\TestDatabase;

/** @return array<string, string> column => "COLUMN_TYPE|IS_NULLABLE|COLLATION" */
function spec12Columns(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT COLUMN_NAME AS c, COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS k FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
        [TestDatabase::name(), $table],
    ))->mapWithKeys(fn ($r) => [$r->c => $r->t.'|'.$r->n.'|'.($r->k ?? '')])->all();
}

/** @return list<string> */
function spec12Indexes(string $table): array
{
    return collect(DB::connection('migrator')->select(
        'SELECT INDEX_NAME AS i, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS c, MIN(NON_UNIQUE) AS nu FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME ORDER BY INDEX_NAME',
        [TestDatabase::name(), $table],
    ))->map(fn ($r) => ((int) $r->nu === 0 ? 'unique ' : '').$r->i.'('.$r->c.')')->all();
}

const S12_ID = 'bigint unsigned|NO|';
const S12_XREF = 'char(26)|NO|ascii_bin';
const S12_XREF_NULL = 'char(26)|YES|ascii_bin';
const S12_TS = 'datetime(6)|NO|';
const S12_TS_NULL = 'datetime(6)|YES|';
const S12_INT = 'int|NO|';
const S12_INT_NULL = 'int|YES|';
const S12_UINT = 'int unsigned|NO|';
const S12_UINT_NULL = 'int unsigned|YES|';
const S12_BOOL = 'tinyint(1)|NO|';
const S12_ENC = 'text|NO|utf8mb4_0900_ai_ci';
const S12_TEXT_NULL = 'text|YES|utf8mb4_0900_ai_ci';
const S12_HASH = 'char(64)|NO|ascii_bin';

it('creates prv_dsars as in 01b §6.8', function (): void {
    expect(spec12Columns('prv_dsars'))->toBe([
        'id' => S12_ID, 'ulid' => 'char(26)|NO|ascii_bin', 'type' => 'varchar(32)|NO|ascii_bin',
        'requester_name_enc' => S12_ENC, 'requester_contact_enc' => S12_ENC,
        'subject_employee_ulid' => S12_XREF_NULL, 'subject_user_ulid' => S12_XREF_NULL,
        'received_at' => S12_TS, 'due_at' => S12_TS, 'status' => 'varchar(32)|NO|ascii_bin',
        'verified_by' => S12_XREF_NULL, 'verified_at' => S12_TS_NULL, 'outcome' => S12_TEXT_NULL,
        'legal_basis_note' => 'varchar(500)|YES|utf8mb4_0900_ai_ci', 'closed_at' => S12_TS_NULL,
        'version' => S12_UINT, 'created_at' => S12_TS, 'updated_at' => S12_TS,
    ])->and(spec12Indexes('prv_dsars'))->toBe([
        'idx_prv_dsars_status_due_at(status,due_at)',
        'unique PRIMARY(id)',
        'unique uq_prv_dsars_ulid(ulid)',
    ]);
});

it('creates prv_dsar_events and prv_dsar_attachments as in 01b §6.8', function (): void {
    expect(spec12Columns('prv_dsar_events'))->toBe([
        'id' => S12_ID, 'dsar_id' => S12_ID, 'actor_ulid' => S12_XREF, 'action' => 'varchar(32)|NO|ascii_bin',
        'note' => 'varchar(500)|YES|utf8mb4_0900_ai_ci', 'occurred_at' => S12_TS,
    ])->and(spec12Indexes('prv_dsar_events'))->toBe([
        'idx_prv_dsar_events_dsar_id(dsar_id)',
        'unique PRIMARY(id)',
    ])->and(spec12Columns('prv_dsar_attachments'))->toBe([
        'id' => S12_ID, 'ulid' => 'char(26)|NO|ascii_bin', 'dsar_id' => S12_ID,
        'object_key' => 'varchar(255)|NO|utf8mb4_0900_ai_ci', 'media_type' => 'varchar(64)|NO|ascii_bin',
        'byte_size' => S12_UINT, 'sha256' => S12_HASH, 'uploaded_by' => S12_XREF, 'uploaded_at' => S12_TS,
    ])->and(spec12Indexes('prv_dsar_attachments'))->toBe([
        'idx_prv_dsar_attachments_dsar_id(dsar_id)',
        'unique PRIMARY(id)',
        'unique uq_prv_dsar_attachments_ulid(ulid)',
    ]);
});

it('creates prv_retention_rules and prv_legal_holds as in 01b §6.8', function (): void {
    expect(spec12Columns('prv_retention_rules'))->toBe([
        'id' => S12_ID, 'category' => 'varchar(48)|NO|ascii_bin', 'retain_days' => S12_INT,
        'action' => 'varchar(16)|NO|ascii_bin', 'basis_note' => 'varchar(500)|NO|utf8mb4_0900_ai_ci',
        'version' => S12_INT, 'active' => S12_BOOL, 'updated_by' => S12_XREF, 'updated_at' => S12_TS,
    ])->and(spec12Indexes('prv_retention_rules'))->toBe([
        'unique PRIMARY(id)',
        'unique uq_prv_retention_rules_category_version(category,version)',
    ])->and(spec12Columns('prv_legal_holds'))->toBe([
        'id' => S12_ID, 'ulid' => 'char(26)|NO|ascii_bin', 'subject_type' => 'varchar(64)|NO|ascii_bin',
        'subject_ulid' => S12_XREF, 'reason' => 'varchar(500)|NO|utf8mb4_0900_ai_ci',
        'placed_by' => S12_XREF, 'placed_at' => S12_TS, 'released_by' => S12_XREF_NULL, 'released_at' => S12_TS_NULL,
    ])->and(spec12Indexes('prv_legal_holds'))->toBe([
        'idx_prv_legal_holds_subject_type_subject_ulid(subject_type,subject_ulid)',
        'unique PRIMARY(id)',
        'unique uq_prv_legal_holds_ulid(ulid)',
    ]);
});

it('creates prv_disposal_log and prv_consents as in 01b §6.8', function (): void {
    expect(spec12Columns('prv_disposal_log'))->toBe([
        'id' => S12_ID, 'run_ulid' => 'char(26)|NO|ascii_bin', 'category' => 'varchar(48)|NO|ascii_bin',
        'rule_version' => S12_INT, 'action' => 'varchar(16)|NO|ascii_bin', 'record_count' => S12_UINT,
        'dry_run' => S12_BOOL, 'occurred_at' => S12_TS,
    ])->and(spec12Indexes('prv_disposal_log'))->toBe(['unique PRIMARY(id)'])
        ->and(spec12Columns('prv_consents'))->toBe([
            'id' => S12_ID, 'employee_ulid' => S12_XREF, 'purpose' => 'varchar(32)|NO|ascii_bin',
            'given_at' => S12_TS, 'withdrawn_at' => S12_TS_NULL, 'evidence' => 'json|YES|',
        ])->and(spec12Indexes('prv_consents'))->toBe([
            'idx_prv_consents_employee_ulid_purpose(employee_ulid,purpose)',
            'unique PRIMARY(id)',
        ]);
});

it('creates prv_incidents with the ADR 037 item 21 fields', function (): void {
    expect(spec12Columns('prv_incidents'))->toBe([
        'id' => S12_ID, 'ulid' => 'char(26)|NO|ascii_bin', 'title' => 'varchar(200)|NO|utf8mb4_0900_ai_ci',
        'category' => 'varchar(32)|NO|ascii_bin', 'severity' => 'varchar(16)|NO|ascii_bin',
        'discovered_at' => S12_TS, 'is_personal_data_breach' => S12_BOOL,
        'npc_deadline_at' => S12_TS_NULL, 'npc_notified_at' => S12_TS_NULL, 'subjects_notified_at' => S12_TS_NULL,
        'est_subjects' => S12_UINT_NULL, 'status' => 'varchar(16)|NO|ascii_bin', 'closed_at' => S12_TS_NULL,
        'root_cause' => S12_TEXT_NULL, 'corrective_actions' => S12_TEXT_NULL,
        'reported_by_note' => 'varchar(200)|YES|utf8mb4_0900_ai_ci', 'systems_affected' => S12_TEXT_NULL,
        'data_affected' => S12_TEXT_NULL, 'containment_actions' => S12_TEXT_NULL, 'lessons_learned' => S12_TEXT_NULL,
        'created_by' => S12_XREF, 'version' => S12_UINT, 'created_at' => S12_TS, 'updated_at' => S12_TS,
    ])->and(spec12Indexes('prv_incidents'))->toBe([
        'idx_prv_incidents_status_npc_deadline_at(status,npc_deadline_at)',
        'unique PRIMARY(id)',
        'unique uq_prv_incidents_ulid(ulid)',
    ]);
});

it('creates prv_incident_events as in 01b §6.8 with action', function (): void {
    expect(spec12Columns('prv_incident_events'))->toBe([
        'id' => S12_ID, 'incident_id' => S12_ID, 'actor_ulid' => S12_XREF,
        'action' => 'varchar(32)|NO|ascii_bin', 'note' => 'text|NO|utf8mb4_0900_ai_ci', 'occurred_at' => S12_TS,
    ])->and(spec12Indexes('prv_incident_events'))->toBe([
        'idx_prv_incident_events_incident_id(incident_id)',
        'unique PRIMARY(id)',
    ]);
});

it('adds blocked_at to hr_employees', function (): void {
    expect(spec12Columns('hr_employees')['blocked_at'])->toBe(S12_TS_NULL);
});

it('enforces the enum and subject checks', function (string $table, array $row): void {
    expect(fn () => DB::table($table)->insert($row))->toThrow(QueryException::class);
})->with([
    'dsar type' => ['prv_dsars', ['ulid' => str_pad('D', 26, '0'), 'type' => 'delete', 'requester_name_enc' => 'x', 'requester_contact_enc' => 'x', 'subject_employee_ulid' => str_pad('E', 26, '0'), 'received_at' => '2026-12-01', 'due_at' => '2026-12-20', 'status' => 'received', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01']],
    'dsar status' => ['prv_dsars', ['ulid' => str_pad('D', 26, '0'), 'type' => 'access', 'requester_name_enc' => 'x', 'requester_contact_enc' => 'x', 'subject_employee_ulid' => str_pad('E', 26, '0'), 'received_at' => '2026-12-01', 'due_at' => '2026-12-20', 'status' => 'open', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01']],
    'dsar without subject' => ['prv_dsars', ['ulid' => str_pad('D', 26, '0'), 'type' => 'access', 'requester_name_enc' => 'x', 'requester_contact_enc' => 'x', 'received_at' => '2026-12-01', 'due_at' => '2026-12-20', 'status' => 'received', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01']],
    'retention action' => ['prv_retention_rules', ['category' => 'x', 'retain_days' => 1, 'action' => 'keep', 'basis_note' => 'x', 'version' => 1, 'updated_by' => str_pad('U', 26, '0'), 'updated_at' => '2026-12-01']],
    'incident severity' => ['prv_incidents', ['ulid' => str_pad('I', 26, '0'), 'title' => 'x', 'category' => 'x', 'severity' => 'urgent', 'discovered_at' => '2026-12-01', 'status' => 'open', 'created_by' => str_pad('U', 26, '0'), 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01']],
    'incident status' => ['prv_incidents', ['ulid' => str_pad('I', 26, '0'), 'title' => 'x', 'category' => 'x', 'severity' => 'low', 'discovered_at' => '2026-12-01', 'status' => 'done', 'created_by' => str_pad('U', 26, '0'), 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01']],
]);

it('seeds sixteen retention rules, version 1, idempotently', function (): void {
    $rows = fn () => DB::table('prv_retention_rules')->orderBy('category')->get(['category', 'retain_days', 'action', 'version', 'active', 'updated_at'])->map(fn ($r) => (array) $r)->all();

    expect(DB::table('prv_retention_rules')->count())->toBe(16)
        ->and(DB::table('prv_retention_rules')->where('version', '<>', 1)->count())->toBe(0)
        ->and(DB::table('prv_retention_rules')->where('active', 0)->count())->toBe(0);

    $before = $rows();
    Artisan::call('db:seed', ['--class' => RetentionRulesSeeder::class, '--database' => 'migrator', '--force' => true]);
    expect($rows())->toBe($before);
});

it('keeps app_rw out of the append-only privacy tables', function (string $sql): void {
    expect(fn () => DB::update($sql))->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
})->with([
    'dsar events' => 'UPDATE prv_dsar_events SET note = NULL WHERE id = 0',
    'disposal log' => 'UPDATE prv_disposal_log SET record_count = 0 WHERE id = 0',
    'incident events' => 'UPDATE prv_incident_events SET action = \'x\' WHERE id = 0',
]);

it('connects the retention user and lets it delete archived audit rows only', function (): void {
    expect(DB::connection('retention')->selectOne('SELECT CURRENT_USER() AS u')->u)->toStartWith('app_retention@')
        ->and(DB::connection('retention')->delete('DELETE FROM aud_logs WHERE id = 0'))->toBe(0);

    expect(fn () => DB::connection('retention')->update('UPDATE prv_dsar_events SET note = NULL WHERE id = 0'))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1142));
});
