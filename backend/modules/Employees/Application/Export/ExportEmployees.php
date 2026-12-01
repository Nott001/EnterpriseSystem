<?php

declare(strict_types=1);

namespace Modules\Employees\Application\Export;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Application\Employees\EmployeeList;
use Modules\Employees\Domain\PersonName;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;
use Modules\Shared\Application\Csv\CsvCell;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * GET /employees/export (spec 07 §5, ADR 028 item 12): the list's filters as CSV with the chosen columns. A
 * sensitive column needs the matching reveal permission and an explicit tick; more than 10,000 rows is refused,
 * never cut short; every cell is guarded (VAL-06); the reason, filters, columns and row count are audited.
 */
final readonly class ExportEmployees
{
    public const MAX_ROWS = 10000;

    public const DEFAULT_COLUMNS = ['employee_no', 'surname', 'first_name', 'middle_name', 'suffix', 'department', 'position', 'employment_status', 'status', 'date_hired'];

    /** Columns that are not sensitive; pay amounts are Confidential and open to reports.employees (spec 07 §2). */
    public const PLAIN_COLUMNS = [
        'employee_no', 'surname', 'first_name', 'middle_name', 'suffix', 'display_name', 'sex',
        'department', 'position', 'employment_status', 'status', 'date_hired', 'date_separated', 'separation_reason',
        'city', 'province', 'zip_code', 'basic_rate_centavos', 'honorarium_rate_centavos', 'other_rate_centavos',
        'default_basic_hours_x100', 'payroll_group', 'bank_name',
    ];

    private const CHUNK = 500;

    public function __construct(
        private EmployeeList $list,
        private EmployeeSensitiveData $sensitive,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /** @return list<string> */
    public static function allColumns(): array
    {
        return [...self::PLAIN_COLUMNS, ...EmployeeFields::SENSITIVE];
    }

    /**
     * @param  array<string, string>  $filters  As GET /employees.
     * @param  list<string>  $columns  Validated against allColumns(); empty means DEFAULT_COLUMNS.
     * @param  list<string>  $revealable  The caller's reveal set.
     * @return array{filename: string, write: callable(resource): void}
     */
    public function __invoke(array $filters, array $columns, string $reason, array $revealable): array
    {
        $columns = $columns === [] ? self::DEFAULT_COLUMNS : array_values(array_unique($columns));
        $refused = array_values(array_diff(array_intersect($columns, EmployeeFields::SENSITIVE), $revealable));
        if ($refused !== []) {
            throw new Forbidden('FORBIDDEN', "You don't have permission to export these columns.", ['columns' => $refused]);
        }
        $mayFindByGovernmentId = array_intersect(['sss', 'tin'], $revealable) !== [];
        $query = $this->list->filtered($filters, $mayFindByGovernmentId);
        $rows = (clone $query)->count();
        $max = (int) config('employees.export_max_rows', self::MAX_ROWS);
        if ($rows > $max) {
            throw new DomainRuleViolation('EXPORT_TOO_LARGE', sprintf('This export has %s rows; the limit is %s. Narrow the filters.', number_format($rows), number_format($max)));
        }
        $this->audit->record('employee.exported', new AuditSubject(EmployeeFields::SUBJECT), [], ['filters' => $filters, 'columns' => $columns, 'rows' => $rows], $reason);

        $needsSensitive = array_intersect($columns, EmployeeFields::SENSITIVE) !== [];
        $stamp = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');

        return [
            'filename' => "employees-{$stamp}.csv",
            'write' => function ($out) use ($query, $columns, $needsSensitive): void {
                fputcsv($out, $columns, eol: "\r\n", escape: '');
                $query->orderBy('surname')->orderBy('first_name')->orderBy('id')
                    ->chunk(self::CHUNK, function ($employees) use ($out, $columns, $needsSensitive): void {
                        foreach ($employees as $employee) {
                            /** @var EmployeeRecord $employee */
                            $plain = $needsSensitive ? $this->sensitive->read($employee) : [];
                            $cells = array_map(fn (string $c) => CsvCell::guard(self::cell($employee, $c, $plain)), $columns);
                            fputcsv($out, $cells, eol: "\r\n", escape: '');
                        }
                    });
            },
        ];
    }

    /** @param array<string, string|int|null> $plain */
    private static function cell(EmployeeRecord $e, string $column, array $plain): string
    {
        if (in_array($column, EmployeeFields::SENSITIVE, true)) {
            return (string) EmployeeSensitiveData::display($column, $plain[$column] ?? null);
        }

        return match ($column) {
            'display_name' => PersonName::display($e->first_name, $e->middle_name, $e->surname, $e->suffix),
            'department' => $e->department->name,
            'position' => $e->position->title,
            default => (string) $e->getAttribute($column),
        };
    }
}
