<?php

declare(strict_types=1);

namespace Modules\Reporting\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** reporting.payroll_entries: the payroll projection follows the payroll retention rule. */
final class PayrollEntryRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'reporting.payroll_entries';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['entry_ulid', 'employee_ulid']),
            'rpt_payroll_entries',
            'entry_ulid',
            $batch,
            static function ($rows): void {
                foreach ($rows as $row) {
                    $row = (array) $row;
                    DB::table('rpt_payroll_entries')->where('entry_ulid', $row['entry_ulid'])->update([
                        'employee_name' => AnonymizedName::for((string) $row['employee_ulid']),
                    ]);
                }
            },
        );

        return new DisposalResult($count, 'anonymize');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('rpt_payroll_entries')
            ->whereRaw('DATE_ADD(DATE_FORMAT(pay_date, "%Y-12-31"), INTERVAL ? DAY) <= ?', [
                $retainDays,
                $now->format('Y-m-d H:i:s.u'),
            ])
            ->where('employee_name', 'not like', 'ANONYMIZED-%')
            ->whereNotIn('employee_ulid', $held->ulids('employee'));
    }
}
