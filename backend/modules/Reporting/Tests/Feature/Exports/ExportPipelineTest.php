<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Reporting\Application\Exports\ExportRegistry;
use Modules\Reporting\Application\Exports\ExportScope;
use Modules\Reporting\Contracts\Events\ExportReady;
use Modules\Reporting\Tests\Feature\Support\SalesScenario;
use Tests\Support\SignsIn;

uses(SignsIn::class, SalesScenario::class);

pest()->group('control:AC-03', 'control:VAL-06');

// Spec 11 §4, ADR 035 items 11–16 (VAL-06, the export limits, owner-only downloads, the 24 h purge).

const NOV_PARAMS = ['filter' => ['from' => '2026-11-01', 'to' => '2026-11-30']];

/** @return list<list<string>> */
function exportCsv(object $test, string $id): array
{
    $csv = $test->get("/api/v1/reports/exports/{$id}/download")->assertOk()->streamedContent();
    $handle = fopen('php://memory', 'w+b');
    fwrite($handle, $csv);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, escape: '')) !== false) {
        $rows[] = $row;
    }

    return $rows;
}

function exportOf(object $test, string $report, array $params = [], array $extra = []): string
{
    (fn () => $this->satisfyReauth())->call($test);

    return $test->postJson('/api/v1/reports/exports', ['report' => $report, 'params' => $params, 'format' => 'csv', 'reason' => 'Month-end review'] + $extra)
        ->assertStatus(202)->json('data.id');
}

beforeEach(function (): void {
    Storage::fake('exports');
    $this->startScenario();
    $this->facts = $this->scriptedSales();
    $this->flushSession();
});

it('needs re-authentication and a reason, and audits the report, parameters and row count', function (): void {
    $this->signInAs(['ADMIN']);
    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.daily', 'format' => 'csv', 'reason' => 'x'])->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.daily', 'format' => 'csv'])->assertStatus(422)->assertJsonValidationErrors(['reason']);

    $ready = [];
    Event::listen(ExportReady::class, function (ExportReady $e) use (&$ready): void {
        $ready[] = $e;
    });
    $id = exportOf($this, 'sales.daily', NOV_PARAMS);
    $shown = $this->getJson("/api/v1/reports/exports/{$id}")->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.row_count', 2)->json('data');
    expect($shown['params'])->toEqual(NOV_PARAMS); // key order is the JSON column's
    expect($ready)->toHaveCount(1)->and($ready[0]->exportUlid)->toBe($id)->and($ready[0]->rowCount)->toBe(2);

    $audit = DB::table('aud_logs')->where('action', 'report.exported')->first();
    expect($audit->reason)->toBe('Month-end review')
        ->and(json_decode((string) $audit->changes, true)['after'])->toMatchArray(['report' => 'sales.daily', 'format' => 'csv', 'row_count' => 2]);
    $rows = exportCsv($this, $id);
    expect($rows[0][0])->toBe('date')->and($rows)->toHaveCount(3)
        ->and(DB::table('aud_logs')->where('action', 'report.export_downloaded')->count())->toBe(1);
});

it('fixes a relative range when requested, so the file matches what the requester saw', function (): void {
    $this->signInAs(['ADMIN']);
    $id = exportOf($this, 'sales.transactions', ['filter' => ['preset' => 'this_month']]);
    expect($this->getJson("/api/v1/reports/exports/{$id}")->json('data.params.filter'))->toEqual(['from' => '2026-11-01', 'to' => '2026-11-30']);
});

it('runs with the requester\'s terminal scope, captured at request time', function (): void {
    $this->signInExisting($this->supervisor); // T01 only
    $id = exportOf($this, 'sales.transactions', NOV_PARAMS);
    $rows = exportCsv($this, $id);
    $code = array_search('terminal_code', $rows[0], true);
    expect(array_unique(array_column(array_slice($rows, 1), $code)))->toBe(['T01']);

    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.transactions', 'format' => 'csv', 'reason' => 'x',
        'params' => ['filter' => ['terminal' => $this->t2['id']]]])->assertForbidden()->assertJsonPath('code', 'TERMINAL_OUT_OF_SCOPE');
});

it('reveals senior and PWD references only to a holder who ticks the column', function (): void {
    $this->signInExisting($this->supervisor);
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.discount-lines', 'format' => 'csv', 'reason' => 'BIR book', 'params' => NOV_PARAMS,
        'columns' => ['receipt_no', 'reference']])->assertForbidden();

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    expect(exportCsv($this, exportOf($this, 'sales.discount-lines', NOV_PARAMS)))->not->toContain('reference')
        ->and(exportCsv($this, exportOf($this, 'sales.discount-lines', ['filter' => ['discount' => 'T_SCPWD'] + NOV_PARAMS['filter']], ['columns' => ['reference', 'receipt_no']])))
        ->toBe([['receipt_no', 'reference'], ['T01-00000001', 'OSCA-0012345']]);
});

it('lets only the owner read or download an export, and purges it after 24 hours', function (): void {
    $owner = $this->signInAs(['ADMIN']);
    $id = exportOf($this, 'sales.by-terminal', NOV_PARAMS);
    $key = DB::table('rpt_exports')->where('ulid', $id)->value('file_key');
    expect($key)->toBe("{$owner->ulid}/{$id}.csv");
    Storage::disk('exports')->assertExists($key);

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->getJson("/api/v1/reports/exports/{$id}")->assertNotFound();
    $this->get("/api/v1/reports/exports/{$id}/download")->assertNotFound();
    $this->getJson('/api/v1/reports/exports')->assertOk()->assertJsonCount(0, 'data');

    $this->clock->advance('+25 hours');
    $this->artisan('reporting:purge-exports')->assertSuccessful();
    Storage::disk('exports')->assertMissing($key);
    expect(DB::table('rpt_exports')->where('ulid', $id)->exists())->toBeFalse();
    $this->flushSession();
    $this->signInExisting($owner);
    $this->get("/api/v1/reports/exports/{$id}/download")->assertNotFound();
});

it('refuses an export over the row limit, never cutting it short', function (): void {
    config(['reporting.export_max_rows' => 1]);
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.daily', 'format' => 'csv', 'reason' => 'x', 'params' => NOV_PARAMS])
        ->assertStatus(422)->assertJsonPath('code', 'EXPORT_TOO_LARGE');
    expect(DB::table('rpt_exports')->count())->toBe(0)->and(DB::table('aud_logs')->where('action', 'report.exported')->count())->toBe(0);
});

it('allows ten exports an hour', function (): void {
    config(['rate-limits.exports.per_hour' => 2]);
    $this->signInAs(['ADMIN']);
    exportOf($this, 'sales.daily', NOV_PARAMS);
    exportOf($this, 'sales.daily', NOV_PARAMS);
    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.daily', 'format' => 'csv', 'reason' => 'x'])->assertStatus(429);
});

it('records a print export with no file, and serves its rows to the print view', function (): void {
    $this->signInAs(['ADMIN'], ['display_name' => 'Ana Admin']);
    $this->satisfyReauth();
    $export = $this->postJson('/api/v1/reports/exports', ['report' => 'sales.by-terminal', 'format' => 'pdf', 'reason' => 'Board pack', 'params' => NOV_PARAMS])
        ->assertCreated()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.row_count', 2)->json('data');
    expect(DB::table('rpt_exports')->where('ulid', $export['id'])->value('file_key'))->toBeNull();
    $this->getJson("/api/v1/reports/exports/{$export['id']}/rows")->assertOk()->assertJsonCount(2, 'data.rows')
        ->assertJsonPath('data.columns.1', 'terminal_code')->assertJsonPath('data.exported_by', 'Ana Admin');
    $this->get("/api/v1/reports/exports/{$export['id']}/download")->assertNotFound();

    config(['reporting.print_max_rows' => 1]);
    $this->postJson('/api/v1/reports/exports', ['report' => 'sales.by-terminal', 'format' => 'pdf', 'reason' => 'x', 'params' => NOV_PARAMS])
        ->assertStatus(422)->assertJsonPath('code', 'EXPORT_TOO_LARGE');
});

it('declares sales columns that the report rows actually carry', function (): void {
    $registry = app(ExportRegistry::class);
    $scope = new ExportScope('U', 'Test', null, []);
    foreach ($registry->keys() as $key) {
        if (! str_starts_with($key, 'sales.')) {
            continue;
        }
        $definition = $registry->get($key);
        $first = null;
        $definition->each($definition->normalize(NOV_PARAMS), $scope, $definition->columns(), function (array $row) use (&$first): void {
            $first ??= $row;
        });
        expect($key.':'.($first === null ? 'none' : 'ok'))->toBe($key.':ok')
            ->and(array_values(array_diff($definition->columns(), array_keys($first))))->toBe([], $key);
    }
});

it('exports the audit trail with guarded cells that survive commas, quotes and line breaks', function (): void {
    app(AuditLogger::class)->record('user.created', reason: '=1+1');
    app(AuditLogger::class)->record('user.disabled', reason: "Left, \"for good\"\nper HR");
    $this->signInAs(['AUDITOR']);
    $rows = exportCsv($this, exportOf($this, 'audit.logs', ['filter' => ['module' => 'user']]));
    $reason = array_search('reason', $rows[0], true);

    expect($rows)->toHaveCount(3)->and(array_column(array_slice($rows, 1), $reason))->toBe(["'=1+1", "Left, \"for good\"\nper HR"]);
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'audit.logs', 'format' => 'csv', 'reason' => 'x', 'params' => ['filter' => ['ip' => 'localhost']]])
        ->assertStatus(422)->assertJsonValidationErrors(['ip']);

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'audit.logs', 'format' => 'csv', 'reason' => 'x'])->assertForbidden();
});

it('stops serving an export once its owner no longer holds the report\'s permission', function (): void {
    $user = $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $print = $this->postJson('/api/v1/reports/exports', ['report' => 'sales.by-terminal', 'format' => 'pdf', 'reason' => 'Board pack', 'params' => NOV_PARAMS])
        ->assertCreated()->json('data.id');
    $csv = exportOf($this, 'sales.by-terminal', NOV_PARAMS);
    $this->getJson("/api/v1/reports/exports/{$print}/rows")->assertOk();

    app(RoleRepository::class)->setRoles($user->id, ['HR'], null, null);
    DB::table('iam_users')->where('id', $user->id)->increment('version'); // as a role change in User Accounts does
    $this->flushSession();
    $this->signInExisting($user->fresh());

    $this->getJson("/api/v1/reports/exports/{$print}/rows")->assertForbidden();
    $this->get("/api/v1/reports/exports/{$csv}/download")->assertForbidden();
});
