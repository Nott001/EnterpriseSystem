<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Loans;

use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Application\Periods\Periods;
use Modules\Payroll\Domain\Loans\LoanStatus;
use Modules\Payroll\Domain\Loans\LoanType;
use Modules\Payroll\Infrastructure\Persistence\LedgerRecord;
use Modules\Payroll\Infrastructure\Persistence\LoanRecord;
use Modules\Payroll\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Loans and savings deposits (spec 10 §4.4, ADR 034 items 7 and 9). The balance starts at the principal (a savings
 * deposit's opening balance) and moves only on release. The principal can change until the first ledger posting;
 * after that only the amortization and the status. Every change is audited.
 */
final readonly class Loans
{
    public const SUBJECT = 'pay_loan';

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private PayrollAudit $audit,
        private UlidGenerator $ulids,
        private ActorResolver $actors,
        private EmployeeDirectory $employees,
        private Periods $periods,
    ) {}

    /** @param array{employee_id: string, type: string, principal_centavos: int, amortization_centavos: int, start_period_id: string} $input */
    public function create(array $input): LoanRecord
    {
        return $this->transactions->run(function () use ($input): LoanRecord {
            $employee = $this->employees->find($input['employee_id']);
            if ($employee === null || $employee->status !== 'active') {
                throw PayrollErrors::field('employee_id', 'Choose an active employee.');
            }
            $period = $this->periods->find($input['start_period_id']);
            $type = LoanType::from($input['type']);
            if (! $type->isSavings() && $input['principal_centavos'] < 1) {
                throw PayrollErrors::field('principal_centavos', 'Enter the amount borrowed.');
            }

            $loan = new LoanRecord;
            $loan->ulid = $this->ulids->generate()->value;
            $loan->employee_ulid = $employee->ulid;
            $loan->type = $type->value;
            $loan->principal_centavos = $input['principal_centavos'];
            $loan->amortization_centavos = $input['amortization_centavos'];
            $loan->balance_centavos = $input['principal_centavos'];
            $loan->start_period_id = $period->id;
            $loan->status = LoanStatus::Active->value;
            $loan->created_by = $this->actors->currentUserUlid() ?? throw new \LogicException('Loan changes need a signed-in user.');
            $this->versioned->save($loan);
            $this->audit->created('pay_loan.created', self::SUBJECT, $loan->ulid, self::snapshot($loan) + ['employee_id' => $employee->ulid, 'start_period' => $period->code]);

            return $loan;
        });
    }

    /** @param array{principal_centavos?: int, amortization_centavos?: int, status?: string} $input */
    public function update(LoanRecord $loan, array $input): LoanRecord
    {
        return $this->transactions->run(function () use ($loan, $input): LoanRecord {
            $before = self::snapshot($loan);
            if (array_key_exists('principal_centavos', $input) && $input['principal_centavos'] !== (int) $loan->principal_centavos) {
                if ($this->posted($loan)) {
                    throw PayrollErrors::field('principal_centavos', 'The principal is fixed once a deduction has been posted.');
                }
                $loan->principal_centavos = $input['principal_centavos'];
                $loan->balance_centavos = $input['principal_centavos'];
            }
            if (array_key_exists('amortization_centavos', $input)) {
                $loan->amortization_centavos = $input['amortization_centavos'];
            }
            if (array_key_exists('status', $input)) {
                $loan->status = LoanStatus::from($input['status'])->value;
            }
            $this->versioned->save($loan);
            $this->audit->changed('pay_loan.updated', self::SUBJECT, $loan->ulid, $before, self::snapshot($loan));

            return $loan;
        });
    }

    public function find(string $ulid): LoanRecord
    {
        return LoanRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    public function posted(LoanRecord $loan): bool
    {
        return LedgerRecord::query()->where('loan_id', $loan->id)->exists();
    }

    /** @return array<string, mixed> */
    public static function snapshot(LoanRecord $loan): array
    {
        return [
            'type' => $loan->type, 'principal_centavos' => (int) $loan->principal_centavos, 'amortization_centavos' => (int) $loan->amortization_centavos,
            'balance_centavos' => (int) $loan->balance_centavos, 'status' => $loan->status,
        ];
    }
}
