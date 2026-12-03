<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

// Spec 07's employee export and the remittance IDs through the pipeline (ADR 035 items 11 and 15).

beforeEach(fn () => Storage::fake('exports'));

/** @return list<list<string>> */
function pipelineCsv(object $test, string $report, array $params = [], array $columns = []): array
{
    (fn () => $this->satisfyReauth())->call($test);
    $id = $test->postJson('/api/v1/reports/exports', ['report' => $report, 'params' => $params, 'format' => 'csv', 'reason' => 'Audit', 'columns' => $columns])
        ->assertStatus(202)->json('data.id');
    $lines = preg_split('/\r\n/', trim($test->get("/api/v1/reports/exports/{$id}/download")->assertOk()->streamedContent())) ?: [];

    return array_map(fn (string $l) => str_getcsv($l, ',', '"', ''), $lines);
}

it('exports the directory with guarded cells, and a ticked sensitive column only for those who may reveal it', function (): void {
    EmployeeFixtures::employee(['first_name' => '=1+1']);
    $this->signInAs(['HR']);
    $rows = pipelineCsv($this, 'employees.directory');
    expect($rows[1][array_search('first_name', $rows[0], true)])->toBe("'=1+1")
        ->and(implode(',', array_merge(...$rows)))->not->toContain('123-456-789');
    expect(pipelineCsv($this, 'employees.directory', [], ['employee_no', 'tin']))->toBe([['employee_no', 'tin'], ['EMP-2026-0001', '123-456-789']]);

    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'employees.directory', 'format' => 'csv', 'reason' => 'x', 'columns' => ['tin']])->assertForbidden();
    $this->postJson('/api/v1/reports/exports', ['report' => 'employees.directory', 'format' => 'csv', 'reason' => 'x', 'columns' => ['photo_key']])
        ->assertStatus(422)->assertJsonPath('code', 'EXPORT_UNKNOWN_COLUMNS');

    $this->flushSession();
    $this->signInAs(['PAYROLL_APPROVER']); // no reports.employees
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'employees.directory', 'format' => 'csv', 'reason' => 'x'])->assertForbidden();
});

it('puts plain government IDs in a remittance export only for a holder who ticks them', function (): void {
    $officer = $this->signInAs(['PAYROLL_OFFICER']); // employees.read_pay_ids
    $run = $this->submittedRun();
    $this->approveAndRelease($run['id'], $this->makeUser(['PAYROLL_APPROVER']));
    $this->flushSession();
    $this->signInExisting($officer);
    $month = substr((string) DB::table('pay_periods')->where('code', '2026-11-A')->value('pay_date'), 0, 7);

    $plain = pipelineCsv($this, 'payroll.remittances', ['month' => $month], ['employee_no', 'tin']);
    $tin = $plain[1][1];
    expect($tin)->toMatch('/^123-456-\d{3}$/');
    $masked = pipelineCsv($this, 'payroll.remittances', ['month' => $month]);
    expect($masked[0])->toContain('tin_masked')->not->toContain('tin')
        ->and(implode(',', $masked[1]))->not->toContain($tin)
        ->and($masked[1][array_search('tin_masked', $masked[0], true)])->toBe('•••• '.substr(str_replace('-', '', $tin), -4));

    $this->flushSession();
    $this->signInAs(['AUDITOR']); // reports.payroll, but no read_sensitive or read_pay_ids
    $this->satisfyReauth();
    $this->postJson('/api/v1/reports/exports', ['report' => 'payroll.remittances', 'format' => 'csv', 'reason' => 'x', 'params' => ['month' => $month], 'columns' => ['sss']])
        ->assertForbidden();
    $this->postJson('/api/v1/reports/exports', ['report' => 'payroll.register', 'format' => 'csv', 'reason' => 'x'])->assertStatus(400);
});
