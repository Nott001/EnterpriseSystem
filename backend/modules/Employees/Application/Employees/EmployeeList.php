<?php

declare(strict_types=1);

namespace Modules\Employees\Application\Employees;

use Illuminate\Database\Eloquent\Builder;
use Modules\Employees\Domain\GovernmentId;
use Modules\Employees\Domain\GovernmentIdKind;
use Modules\Employees\Domain\InvalidGovernmentId;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;
use Modules\Employees\Infrastructure\Persistence\PositionRecord;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

/**
 * GET /employees (spec 07 §5, ADR 028 item 15): prefix search on surname, first name and employee number; exact
 * government-ID search through the SSS and TIN blind indexes, only for callers who may reveal government IDs.
 */
final readonly class EmployeeList
{
    private const STATUSES = [EmployeeRecord::STATUS_ACTIVE, EmployeeRecord::STATUS_SEPARATED];

    private const EMPLOYMENT = ['regular', 'probationary', 'contractual', 'part_time', 'project'];

    public function __construct(private EmployeeSensitiveData $sensitive) {}

    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(
            ['surname', 'employee_no', 'date_hired'],
            ['q', 'gov_id', 'department', 'position', 'employment_status', 'status', 'city', 'province'],
            'surname',
        );
    }

    /** @param bool $mayFindByGovernmentId The caller may reveal SSS and TIN (read_sensitive or read_pay_ids). */
    public function page(ListQuery $query, bool $mayFindByGovernmentId): Paginator
    {
        $builder = $this->filtered($query->filters, $mayFindByGovernmentId);

        $total = (clone $builder)->count();
        foreach ($query->sort as ['field' => $field, 'dir' => $dir]) {
            $builder->orderBy($field, $dir);
            if ($field === 'surname') {
                $builder->orderBy('first_name', $dir);
            }
        }
        $builder->orderBy('id');

        return new Paginator(array_values($builder->forPage($query->pageNumber, $query->pageSize)->get()->all()), $query->pageNumber, $query->pageSize, $total);
    }

    /**
     * The list's filters as a query (also used by the export).
     *
     * @param  array<string, string>  $f
     * @return Builder<EmployeeRecord>
     */
    public function filtered(array $f, bool $mayFindByGovernmentId): Builder
    {
        $builder = EmployeeRecord::query()->with(['department', 'position'])->whereNull('blocked_at');

        if (isset($f['q'])) {
            $q = trim($f['q']);
            if ($q === '' || mb_strlen($q, 'UTF-8') > 100) {
                throw self::invalid('filter[q]', 'filter[q] must be 1 to 100 characters long.');
            }
            $prefix = addcslashes($q, '\\%_').'%';
            $builder->where(fn (Builder $w) => $w->where('surname', 'like', $prefix)
                ->orWhere('first_name', 'like', $prefix)
                ->orWhere('employee_no', 'like', $prefix));
        }
        if (isset($f['gov_id'])) {
            if (! $mayFindByGovernmentId) {
                throw new Forbidden('FORBIDDEN', "You don't have permission to search by government ID.");
            }
            $this->whereGovernmentId($builder, $f['gov_id']);
        }
        if (isset($f['status'])) {
            self::assertIn('status', $f['status'], self::STATUSES);
            $builder->where('status', $f['status']);
        }
        if (isset($f['employment_status'])) {
            self::assertIn('employment_status', $f['employment_status'], self::EMPLOYMENT);
            $builder->where('employment_status', $f['employment_status']);
        }
        if (isset($f['department'])) {
            $builder->where('department_id', DepartmentRecord::query()->where('ulid', $f['department'])->value('id') ?? 0);
        }
        if (isset($f['position'])) {
            $builder->where('position_id', PositionRecord::query()->where('ulid', $f['position'])->value('id') ?? 0);
        }
        foreach (['city', 'province'] as $place) {
            if (isset($f[$place])) {
                $builder->where($place, $f[$place]);
            }
        }

        return $builder;
    }

    /** @param Builder<EmployeeRecord> $builder */
    private function whereGovernmentId(Builder $builder, string $input): void
    {
        $indexes = [];
        foreach ([[GovernmentIdKind::Sss, 'sss_bidx'], [GovernmentIdKind::Tin, 'tin_bidx']] as [$kind, $column]) {
            try {
                $indexes[$column] = $this->sensitive->blindIndex(GovernmentId::fromInput($kind, $input));
            } catch (InvalidGovernmentId) {
                // Not this kind.
            }
        }
        if ($indexes === []) {
            $builder->whereRaw('1 = 0');

            return;
        }
        $builder->where(function (Builder $w) use ($indexes): void {
            foreach ($indexes as $column => $index) {
                $w->orWhere($column, $index);
            }
        });
    }

    /** @param list<string> $allowed */
    private static function assertIn(string $field, string $value, array $allowed): void
    {
        if (! in_array($value, $allowed, true)) {
            throw self::invalid("filter[{$field}]", "filter[{$field}] must be one of ".implode(', ', $allowed).'.');
        }
    }

    private static function invalid(string $parameter, string $message): InvalidQueryParameter
    {
        return new InvalidQueryParameter('INVALID_QUERY_PARAMETER', $message, ['parameter' => $parameter]);
    }
}
