<?php

declare(strict_types=1);

namespace Modules\Employees\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** employees.block: hide separated employees from HR screens after three years (ADR 037 item 11). */
final class EmployeeBlockRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'employees.block';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['id']),
            'hr_employees',
            'id',
            $batch,
            static function ($rows) use ($now): void {
                DB::table('hr_employees')->whereIn('id', $rows->pluck('id')->all())->update([
                    'blocked_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
            },
        );

        return new DisposalResult($count, 'block');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('hr_employees')
            ->where('status', 'separated')
            ->where('date_separated', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d'))
            ->whereNull('blocked_at')
            ->whereNotIn('ulid', $held->ulids('employee'));
    }
}
