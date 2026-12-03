<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Retention;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** privacy.dsars: delete closed requests and their attachments after five years (ADR 037 item 13). */
final class DsarRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'privacy.dsars';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        return new DisposalResult(
            $this->deleteInBatches($this->eligible($retainDays, $held, $now), 'prv_dsars', 'id', $batch),
            'delete',
        );
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('prv_dsars')
            ->whereNotNull('closed_at')
            ->where('closed_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'))
            ->whereNotIn('ulid', $held->ulids('dsar'));
    }
}
