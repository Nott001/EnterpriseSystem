<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Employees\Contracts\EmployeeSummary;
use Modules\Employees\Contracts\PayDefaults;
use Modules\Employees\Domain\PersonName;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;

/** What other modules may read about employees (01 §2): directory fields and pay defaults, never SPI. */
final class DatabaseEmployeeDirectory implements EmployeeDirectory
{
    public function find(string $ulid): ?EmployeeSummary
    {
        $employee = EmployeeRecord::query()->with(['department', 'position'])->where('ulid', $ulid)->first();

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
            ->where(fn (Builder $w) => $w->where('surname', 'like', $prefix)->orWhere('first_name', 'like', $prefix)->orWhere('employee_no', 'like', $prefix))
            ->orderBy('surname')->orderBy('first_name')->orderBy('id')
            ->limit(max(1, min($limit, 50)))
            ->get()->map(fn (EmployeeRecord $e) => self::summary($e))->all());
    }

    public function payDefaults(string $ulid): ?PayDefaults
    {
        $e = EmployeeRecord::query()->where('ulid', $ulid)->first();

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
            ->where('payroll_group', $group)
            ->where('date_hired', '<=', $date)
            ->where(fn (Builder $w) => $w->where('status', EmployeeRecord::STATUS_ACTIVE)->orWhere('date_separated', '>=', $date))
            ->where('status', '!=', 'anonymized')
            ->orderBy('employee_no')
            ->get()->map(fn (EmployeeRecord $e) => self::summary($e))->all());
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
