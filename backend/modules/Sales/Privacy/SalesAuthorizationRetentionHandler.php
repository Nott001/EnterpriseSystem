<?php

declare(strict_types=1);

namespace Modules\Sales\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** sales.authorizations: delete supervisor authorizations one day after expiry (ADR 037 item 13). */
final class SalesAuthorizationRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'sales.authorizations';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        return new DisposalResult(
            $this->deleteInBatches($this->eligible($retainDays, $held, $now), 'pos_authorizations', 'id', $batch),
            'delete',
        );
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        $heldSales = $held->ulids('sale');

        return DB::table('pos_authorizations')
            ->where('expires_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'))
            ->when($heldSales !== [], fn ($q) => $q->whereNotIn(
                'sale_id',
                DB::table('pos_sales')->whereIn('ulid', $heldSales)->select('id'),
            ));
    }
}
