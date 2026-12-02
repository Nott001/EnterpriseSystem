<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure;

use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Application\Employees\EmployeeList;
use Modules\Employees\Contracts\EmployeeExportRows;
use Modules\Employees\Domain\PersonName;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;

/**
 * The directory as export rows (ADR 035 item 15, columns from ADR 028 item 12). Sensitive columns are decrypted
 * only when asked for; Reporting has already checked the requester may reveal them.
 */
final readonly class EmployeeExportAdapter implements EmployeeExportRows
{
    /** Columns that are not sensitive; pay amounts are Confidential and open to reports.employees (spec 07 §2). */
    public const PLAIN_COLUMNS = [
        'employee_no', 'surname', 'first_name', 'middle_name', 'suffix', 'display_name', 'sex',
        'department', 'position', 'employment_status', 'status', 'date_hired', 'date_separated', 'separation_reason',
        'city', 'province', 'zip_code', 'basic_rate_centavos', 'honorarium_rate_centavos', 'other_rate_centavos',
        'default_basic_hours_x100', 'payroll_group', 'bank_name',
    ];

    public const DEFAULT_COLUMNS = ['employee_no', 'surname', 'first_name', 'middle_name', 'suffix', 'department', 'position', 'employment_status', 'status', 'date_hired'];

    private const CHUNK = 500;

    public function __construct(private EmployeeList $list, private EmployeeSensitiveData $sensitive) {}

    public function columns(): array
    {
        return [...self::PLAIN_COLUMNS, ...EmployeeFields::SENSITIVE];
    }

    public function defaultColumns(): array
    {
        return self::DEFAULT_COLUMNS;
    }

    public function revealPermissions(string $column): array
    {
        if (! in_array($column, EmployeeFields::SENSITIVE, true)) {
            return [];
        }

        return in_array($column, EmployeeFields::PAY_IDS, true) ? ['employees.read_sensitive', 'employees.read_pay_ids'] : ['employees.read_sensitive'];
    }

    public function count(array $filters, bool $mayFindByGovernmentId): int
    {
        return $this->list->filtered($filters, $mayFindByGovernmentId)->count();
    }

    public function rows(array $filters, array $columns, bool $mayFindByGovernmentId): iterable
    {
        $needsSensitive = array_intersect($columns, EmployeeFields::SENSITIVE) !== [];
        $query = $this->list->filtered($filters, $mayFindByGovernmentId)->orderBy('surname')->orderBy('first_name')->orderBy('id');
        foreach ($query->lazy(self::CHUNK) as $employee) {
            /** @var EmployeeRecord $employee */
            $plain = $needsSensitive ? $this->sensitive->read($employee) : [];
            yield array_map(fn (string $c) => self::cell($employee, $c, $plain), $columns);
        }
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
