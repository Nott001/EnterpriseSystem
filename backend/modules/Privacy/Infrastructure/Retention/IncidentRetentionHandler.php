<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Retention;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** privacy.incidents: clear free text from closed incidents after ten years, keeping the counts. */
final class IncidentRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'privacy.incidents';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['id']),
            'prv_incidents',
            'id',
            $batch,
            static function ($rows): void {
                DB::table('prv_incidents')->whereIn('id', $rows->pluck('id')->all())->update([
                    'title' => 'ANONYMIZED',
                    'root_cause' => null,
                    'corrective_actions' => null,
                    'reported_by_note' => null,
                    'systems_affected' => null,
                    'data_affected' => null,
                    'containment_actions' => null,
                    'lessons_learned' => null,
                ]);
            },
        );

        return new DisposalResult($count, 'anonymize');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('prv_incidents')
            ->where('status', 'closed')
            ->whereNotNull('closed_at')
            ->where('closed_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'))
            ->where('title', '!=', 'ANONYMIZED')
            ->whereNotIn('ulid', $held->ulids('incident'));
    }
}
