<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Loans;

use Modules\Payroll\Domain\Loans\LoanStatus;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

final class LoanList
{
    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(['created_at', 'balance_centavos'], ['employee_id', 'status', 'type'], '-created_at');
    }

    public function page(ListQuery $query): Paginator
    {
        $builder = LoanRecord::query();
        $f = $query->filters;
        if (isset($f['employee_id'])) {
            $builder->where('employee_ulid', $f['employee_id']);
        }
        if (isset($f['status'])) {
            LoanStatus::tryFrom($f['status']) ?? throw self::invalid('filter[status]', 'filter[status] must be active, paused or closed.');
            $builder->where('status', $f['status']);
        }
        if (isset($f['type'])) {
            LoanType::tryFrom($f['type']) ?? throw self::invalid('filter[type]', 'filter[type] is not a loan type.');
            $builder->where('type', $f['type']);
        }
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
