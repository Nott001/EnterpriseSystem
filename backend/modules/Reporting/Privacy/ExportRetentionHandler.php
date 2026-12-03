<?php

declare(strict_types=1);

namespace Modules\Reporting\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionHandler;
use Modules\Shared\Application\TransactionManager;

/** reporting.exports: delete export rows and their private files after 24 hours (ADR 035 item 13). */
final readonly class ExportRetentionHandler implements RetentionHandler
{
    public function __construct(private TransactionManager $transactions) {}

    public function category(): string
    {
        return 'reporting.exports';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $query = $this->eligible($retainDays, $now);
        $total = 0;

        while (true) {
            $rows = (clone $query)->orderBy('id')->limit($batch)->get(['id', 'file_key']);
            if ($rows->isEmpty()) {
                break;
            }

            $this->transactions->run(static function () use ($rows): void {
                foreach ($rows as $row) {
                    $row = (array) $row;
                    if ($row['file_key'] !== null) {
                        Storage::disk('exports')->delete((string) $row['file_key']);
                    }
                }
                DB::table('rpt_exports')->whereIn('id', $rows->pluck('id')->all())->delete();
            });

            $ids = $rows->pluck('id')->all();
            $query->whereNotIn('id', $ids);
            $total += count($ids);
        }

        return new DisposalResult($total, 'delete');
    }

    private function eligible(int $retainDays, DateTimeImmutable $now): Builder
    {
        return DB::table('rpt_exports')
            ->where('created_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'));
    }
}
