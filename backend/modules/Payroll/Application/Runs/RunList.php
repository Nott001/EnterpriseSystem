<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Runs;

use Illuminate\Database\Eloquent\Builder;
use Modules\Payroll\Domain\Runs\RunStatus;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

/** Paged lists of runs, newest first, and of a run's entries (02 §4). */
final class RunList
{
    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(['created_at'], ['status', 'payroll_group'], '-created_at');
    }

    public static function entrySpec(): ListQuerySpec
    {
        return new ListQuerySpec(['employee_no', 'employee_name', 'net_centavos'], ['status'], 'employee_no');
    }

    public function page(ListQuery $query): Paginator
    {
        $builder = RunRecord::query();
        $f = $query->filters;
        if (isset($f['status'])) {
            if (RunStatus::tryFrom($f['status']) === null) {
                throw self::invalid('filter[status]', 'filter[status] must be draft, computed, submitted, approved or released.');
            }
            $builder->where('status', $f['status']);
        }
        if (isset($f['payroll_group'])) {
            if (! in_array($f['payroll_group'], ['SEMI_MONTHLY', 'MONTHLY'], true)) {
                throw self::invalid('filter[payroll_group]', 'filter[payroll_group] must be SEMI_MONTHLY or MONTHLY.');
            }
            $builder->where('payroll_group', $f['payroll_group']);
        }

        return self::paginate($builder, $query);
    }

    public function entries(RunRecord $run, ListQuery $query): Paginator
    {
        $builder = EntryRecord::query()->where('run_id', $run->id);
        if ($query->q !== null) {
            $prefix = addcslashes($query->q, '\\%_').'%';
            $builder->where(fn (Builder $w) => $w->where('employee_no', 'like', $prefix)->orWhere('employee_name', 'like', $prefix)
                ->orWhere('employee_name', 'like', '% '.$prefix));
        }
        if (isset($query->filters['status'])) {
            if (! in_array($query->filters['status'], ['draft', 'computed', 'error'], true)) {
                throw self::invalid('filter[status]', 'filter[status] must be draft, computed or error.');
            }
            $builder->where('status', $query->filters['status']);
        }

        return self::paginate($builder, $query);
    }

    /** @param Builder<RunRecord>|Builder<EntryRecord> $builder */
    private static function paginate(Builder $builder, ListQuery $query): Paginator
    {
        $total = (clone $builder)->count();
        foreach ($query->sort as ['field' => $field, 'dir' => $dir]) {
            $builder->orderBy($field, $dir);
        }
        $builder->orderBy('id');

        return new Paginator(array_values($builder->forPage($query->pageNumber, $query->pageSize)->get()->all()), $query->pageNumber, $query->pageSize, $total);
    }

    private static function invalid(string $parameter, string $message): InvalidQueryParameter
    {
        return new InvalidQueryParameter('INVALID_QUERY_PARAMETER', $message, ['parameter' => $parameter]);
    }
}
