<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Payroll\Application\Loans\LoanList;
use Modules\Payroll\Application\Loans\Loans;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Http\Requests\LoanRequest;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Loans and savings deposits (spec 10 §4.4, §6; ADR 034 items 7 and 9). */
final class LoansController
{
    use HandlesETags;
    use Responds;

    public function __construct(private readonly Loans $loans, private readonly EmployeeDirectory $employees) {}

    public function index(Request $request, LoanList $list): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $list->page(ListQuery::fromArray($query, LoanList::spec()));
        /** @var list<LoanRecord> $items */
        $items = $page->items;

        return self::many(array_map(fn (LoanRecord $l) => $this->loan($l), $items), $page->meta());
    }

    public function store(LoanRequest $request): JsonResponse
    {
        /** @var array{employee_id: string, type: string, principal_centavos: int, amortization_centavos: int, start_period_id: string} $input */
        $input = $request->validated();
        $loan = $this->loans->create($input);

        return self::one($this->detail($loan), 201, '/api/v1/payroll/loans/'.$loan->ulid);
    }

    public function show(string $loan): JsonResponse
    {
        return self::one($this->detail($this->loans->find($loan)));
    }

    public function update(LoanRequest $request, string $loan): JsonResponse
    {
        $record = $this->loans->find($loan);
        $this->assertIfMatch($request, $this->etag($record->ulid, (int) $record->version));
        /** @var array{principal_centavos?: int, amortization_centavos?: int, status?: string} $input */
        $input = $request->validated();

        return self::one($this->detail($this->loans->update($record, $input)));
    }

    /** @return array<string, mixed> */
    private function loan(LoanRecord $l): array
    {
        $employee = $this->employees->find($l->employee_ulid);
        $period = DB::table('pay_periods')->where('id', $l->start_period_id)->first(['ulid', 'code']);
        $type = LoanType::from($l->type);

        return [
            'id' => $l->ulid,
            'employee' => ['id' => $l->employee_ulid, 'employee_no' => $employee?->employeeNo, 'name' => $employee?->displayName],
            'type' => $type->value, 'type_label' => $type->label(), 'is_savings' => $type->isSavings(),
            'principal_centavos' => (int) $l->principal_centavos, 'amortization_centavos' => (int) $l->amortization_centavos,
            'balance_centavos' => (int) $l->balance_centavos, 'status' => $l->status,
            'start_period' => ['id' => $period?->ulid, 'code' => $period?->code],
            'created_at' => PayrollPresenter::iso($l->created_at),
            'etag' => $this->etag($l->ulid, (int) $l->version),
        ];
    }

    /**
     * The loan with its ledger history, oldest first.
     *
     * @return array<string, mixed>
     */
    private function detail(LoanRecord $l): array
    {
        $ledger = DB::table('pay_loan_ledger as g')
            ->join('pay_entries as e', 'e.id', '=', 'g.entry_id')->join('pay_runs as r', 'r.id', '=', 'e.run_id')
            ->join('pay_periods as p', 'p.id', '=', 'r.period_id')
            ->where('g.loan_id', $l->id)->orderBy('g.id')
            ->get(['g.amount_centavos', 'g.balance_after_centavos', 'g.posted_at', 'r.ulid as run_ulid', 'p.code as period_code']);

        return $this->loan($l) + [
            'principal_editable' => $ledger->isEmpty(),
            'ledger' => $ledger->map(fn ($g) => [
                'amount_centavos' => (int) $g->amount_centavos, 'balance_after_centavos' => (int) $g->balance_after_centavos,
                'posted_at' => PayrollPresenter::iso((string) $g->posted_at), 'run_id' => $g->run_ulid, 'period_code' => $g->period_code,
            ])->all(),
        ];
    }
}
