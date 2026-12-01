<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Application\Export\ExportEmployees;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

/** @return list<list<string>> */
function csvRows(string $csv): array
{
    $rows = array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), preg_split('/\r\n/', trim($csv)) ?: []);

    return array_values($rows);
}

beforeEach(function (): void {
    $this->employee = EmployeeFixtures::employee(['first_name' => '=1+1', 'city' => '@SUM(A1)']);
});

it('escapes formula-leading cells, needs a reason, audits, and leaves out SPI unless ticked', function (): void {
    $this->signInAs(['HR']);
    $this->satisfyReauth();

    $response = $this->get('/api/v1/employees/export?reason=Quarterly%20headcount')->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=utf-8')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="employees-\d{8}T\d{6}Z\.csv"$/');
    $rows = csvRows($response->streamedContent());
    expect($rows[0])->toBe(ExportEmployees::DEFAULT_COLUMNS)
        ->and($rows[1][array_search('first_name', $rows[0], true)])->toBe("'=1+1")
        ->and($response->streamedContent())->not->toContain('123456789')->not->toContain('1995-03-14');

    $audit = DB::table('aud_logs')->where('action', 'employee.exported')->first();
    expect($audit->reason)->toBe('Quarterly headcount')
        ->and(json_decode((string) $audit->changes, true)['after'])->toMatchArray(['rows' => 1, 'columns' => ExportEmployees::DEFAULT_COLUMNS]);

    $this->get('/api/v1/employees/export')->assertStatus(422)->assertJsonValidationErrors(['reason']);
});

it('includes a ticked SPI column, formatted, for a caller who may reveal it', function (): void {
    $this->signInAs(['HR']);
    $this->satisfyReauth();

    $rows = csvRows($this->get('/api/v1/employees/export?reason=Audit&columns[]=employee_no&columns[]=tin&columns[]=birthdate')->assertOk()->streamedContent());

    expect($rows)->toBe([['employee_no', 'tin', 'birthdate'], ['EMP-2026-0001', '123-456-789', '1995-03-14']]);
});

it('gives 403 to an Administrator asking for tin', function (): void {
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $this->getJson('/api/v1/employees/export?reason=x&columns[]=tin')->assertForbidden();
    $this->getJson('/api/v1/employees/export?reason=x&columns[]=employee_no')->assertOk();
});

it('gives 403 to an Auditor asking for any sensitive column', function (): void {
    $this->signInAs(['AUDITOR']);
    $this->satisfyReauth();

    $this->getJson('/api/v1/employees/export?reason=x&columns[]=birthdate')->assertForbidden();
    $this->getJson('/api/v1/employees/export?reason=x&columns[]=surname')->assertOk();
});

it('needs re-auth and reports.employees', function (): void {
    $this->signInAs(['HR']);
    $this->getJson('/api/v1/employees/export?reason=x')->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('refuses the export to a Payroll Officer, who has no reports.employees', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $this->satisfyReauth();

    $this->getJson('/api/v1/employees/export?reason=x')->assertForbidden();
});

it('applies the list filters and refuses unknown columns', function (): void {
    EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'sss' => null, 'tin' => null]);
    $this->signInAs(['HR']);
    $this->satisfyReauth();

    expect(csvRows($this->get('/api/v1/employees/export?reason=x&columns[]=city')->assertOk()->streamedContent())[1])->toBe(["'@SUM(A1)"]);
    $rows = csvRows($this->get('/api/v1/employees/export?reason=x&columns[]=employee_no&filter[q]=Rey')->assertOk()->streamedContent());
    expect($rows)->toBe([['employee_no'], ['EMP-2026-0002']]);
    $this->getJson('/api/v1/employees/export?reason=x&columns[]=photo_key')->assertStatus(422);
});

it('refuses more than 10,000 rows with 422 EXPORT_TOO_LARGE', function (): void {
    config(['employees.export_max_rows' => 1]);
    EmployeeFixtures::employee(['first_name' => 'Jose', 'surname' => 'Reyes', 'sss' => null, 'tin' => null]);
    $this->signInAs(['HR']);
    $this->satisfyReauth();

    $this->getJson('/api/v1/employees/export?reason=x')->assertStatus(422)->assertJsonPath('code', 'EXPORT_TOO_LARGE');
    expect(DB::table('aud_logs')->where('action', 'employee.exported')->count())->toBe(0);
});
