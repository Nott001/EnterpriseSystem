<?php

declare(strict_types=1);

namespace Modules\Shared\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** shared.idempotency_keys: delete keys older than the active rule's window (01b §6.1, 02 §5). */
final class IdempotencyKeyRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'shared.idempotency_keys';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        return new DisposalResult(
            $this->deleteInBatches($this->eligible($retainDays, $now), 'sys_idempotency_keys', 'id', $batch),
            'delete',
        );
    }

    private function eligible(int $retainDays, DateTimeImmutable $now): Builder
    {
        return DB::table('sys_idempotency_keys')
            ->where('created_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'));
    }
}
