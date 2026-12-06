<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Employees\Application\Employees\EmployeeList;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Employees\Contracts\EmployeeSummary;
use Modules\Employees\Contracts\PayDefaults;
use Modules\Employees\Domain\PersonName;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;

/** What other modules may read about employees (01 §2): directory fields and pay defaults, never SPI. */
final class DatabaseEmployeeDirectory implements EmployeeDirectory
{
    private const REPORT_SORT = ['employee_no' => 'employee_no', 'surname' => 'surname', 'date_hired' => 'date_hired'];

    public function __construct(private readonly EmployeeList $list, private readonly EmployeeSensitiveData $sensitive) {}

    public function roster(): array
    {
        return array_values(EmployeeRecord::query()->with('department')->whereNull('blocked_at')->where('status', '!=', 'anonymized')->orderBy('id')->get()
            ->map(fn (EmployeeRecord $e) => [
                'ulid' => $e->ulid, 'department_ulid' => $e->department->ulid, 'employment_status' => $e->employment_status, 'status' => $e->status,
                'date_hired' => self::date($e->date_hired), 'date_separated' => $e->date_separated === null ? null : self::date($e->date_separated),
            ])->all());
    }

    public function report(array $filters, array $sort, int $page, int $size): array
    {
        unset($filters['gov_id']);
        $query = $this->list->filtered($filters, false)->whereNull('blocked_at')->where('status', '!=', 'anonymized');
        $total = (clone $query)->count();
        foreach ($sort as ['field' => $field, 'dir' => $dir]) {
            if (isset(self::REPORT_SORT[$field])) {
                $query->orderBy(self::REPORT_SORT[$field], $dir === 'desc' ? 'desc' : 'asc');
            }
        }
        $query->orderBy('surname')->orderBy('first_name')->orderBy('id');
        $rows = $query->forPage(max(1, $page), max(1, min(100, $size)))->get()->map(fn (EmployeeRecord $e) => [
            'id' => $e->ulid, 'employee_no' => $e->employee_no, 'display_name' => PersonName::display($e->first_name, $e->middle_name, $e->surname, $e->suffix),
            'department' => $e->department->name, 'position' => $e->position->title, 'status' => $e->status, 'employment_status' => $e->employment_status,
            'date_hired' => self::date($e->date_hired), 'city' => $e->city, 'province' => $e->province,
        ]);

        return ['rows' => array_values($rows->all()), 'total' => $total];
    }

    public function departmentNames(): array
    {
        /** @var array<string, string> $names */
        $names = DepartmentRecord::query()->orderBy('name')->pluck('name', 'ulid')->all();

        return $names;
    }

    public function governmentIds(array $ulids, bool $reveal): array
    {
        $result = [];
        foreach (EmployeeRecord::query()->whereNull('blocked_at')->whereIn('ulid', $ulids ?: [''])->get() as $employee) {
            $plain = $this->sensitive->read($employee);
            $masked = EmployeeSensitiveData::masked($plain);
            $show = function (string $field) use ($plain, $masked, $reveal): ?string {
                $value = $plain[$field] ?? null;
                if ($value === null || $value === '') {
                    return null;
                }

                return $reveal ? (string) EmployeeSensitiveData::display($field, $value) : $masked[$field]['hint'];
            };
            $ids = ['sss' => $show('sss'), 'tin' => $show('tin'), 'philhealth' => $show('philhealth'), 'pagibig' => $show('pagibig')];
            $result[$employee->ulid] = $ids;
        }

        return $result;
    }

    public function find(string $ulid): ?EmployeeSummary
    {
        $employee = EmployeeRecord::query()->with(['department', 'position'])->whereNull('blocked_at')->where('ulid', $ulid)->first();

        return $employee === null ? null : self::summary($employee);
    }

    public function search(string $q, int $limit = 10): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $prefix = addcslashes($q, '\\%_').'%';

        return array_values(EmployeeRecord::query()->with(['department', 'position'])
            ->whereNull('blocked_at')
            ->where(fn (Builder $w) => $w->where('surname', 'like', $prefix)->orWhere('first_name', 'like', $prefix)->orWhere('employee_no', 'like', $prefix))
            ->orderBy('surname')->orderBy('first_name')->orderBy('id')
            ->limit(max(1, min($limit, 50)))
            ->get()->map(fn (EmployeeRecord $e) => self::summary($e))->all());
    }

    public function payDefaults(string $ulid): ?PayDefaults
    {
        $e = EmployeeRecord::query()->whereNull('blocked_at')->where('ulid', $ulid)->first();

        return $e === null ? null : new PayDefaults(
            $e->basic_rate_centavos,
            $e->honorarium_rate_centavos,
            $e->other_rate_centavos,
            $e->default_basic_hours_x100,
            $e->payroll_group,
        );
    }

    public function activeInPayrollGroup(string $group, \DateTimeImmutable $asOf): array
    {
        $date = $asOf->format('Y-m-d');

        return array_values(EmployeeRecord::query()->with(['department', 'position'])
            ->whereNull('blocked_at')
            ->where('payroll_group', $group)
            ->where('date_hired', '<=', $date)
            ->where(fn (Builder $w) => $w->where('status', EmployeeRecord::STATUS_ACTIVE)->orWhere('date_separated', '>=', $date))
            ->where('status', '!=', 'anonymized')
            ->orderBy('employee_no')
            ->get()->map(fn (EmployeeRecord $e) => self::summary($e))->all());
    }

    /** @return list<EmployeeSummary> */
    public function employedDuringPayrollPeriod(string $group, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $from = $start->format('Y-m-d');
        $through = $end->format('Y-m-d');

        return array_values(EmployeeRecord::query()->with(['department', 'position'])
            ->whereNull('blocked_at')
            ->where('payroll_group', $group)
            ->where('date_hired', '<=', $through)
            ->where(fn (Builder $w) => $w->where('status', EmployeeRecord::STATUS_ACTIVE)
                ->orWhere(fn (Builder $separated) => $separated->where('status', EmployeeRecord::STATUS_SEPARATED)->where('date_separated', '>=', $from)))
            ->where('status', '!=', 'anonymized')
            ->orderBy('employee_no')
            ->get()->map(fn (EmployeeRecord $e) => self::summary($e))->all());
    }

    private static function date(mixed $value): string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
    }

    private static function summary(EmployeeRecord $e): EmployeeSummary
    {
        return new EmployeeSummary(
            $e->ulid,
            $e->employee_no,
            PersonName::display($e->first_name, $e->middle_name, $e->surname, $e->suffix),
            $e->status,
            $e->department?->name,
            $e->position?->title,
        );
    }
}
