<?php

declare(strict_types=1);

namespace Modules\Payroll\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\AnonymizedName;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** payroll.records: replace name snapshots after 31 December of the pay year plus the retention period. */
final class PayrollRecordRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'payroll.records';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['e.id', 'e.employee_ulid']),
            'pay_entries',
            'e.id',
            $batch,
            static function ($rows) use ($now): void {
                foreach ($rows as $row) {
                    $row = (array) $row;
                    DB::table('pay_entries')->where('id', $row['id'])->update([
                        'employee_name' => AnonymizedName::for((string) $row['employee_ulid']),
                        'updated_at' => $now->format('Y-m-d H:i:s.u'),
                    ]);
                }
            },
        );

        return new DisposalResult($count, 'anonymize');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('pay_entries as e')
            ->join('pay_runs as r', 'r.id', '=', 'e.run_id')
            ->join('pay_periods as p', 'p.id', '=', 'r.period_id')
            ->whereRaw('DATE_ADD(DATE_FORMAT(p.pay_date, "%Y-12-31"), INTERVAL ? DAY) <= ?', [
                $retainDays,
                $now->format('Y-m-d H:i:s.u'),
            ])
            ->where('e.employee_name', 'not like', 'ANONYMIZED-%')
            ->whereNotIn('e.employee_ulid', $held->ulids('employee'));
    }
}
