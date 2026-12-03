<?php

declare(strict_types=1);

namespace Modules\Sales\Privacy;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\BatchedRetentionHandler;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;

/** sales.discount_references: null senior/PWD references after ten years (ADR 037 item 26). */
final class DiscountReferenceRetentionHandler extends BatchedRetentionHandler
{
    public function category(): string
    {
        return 'sales.discount_references';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($retainDays, $held, $now)->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $count = $this->updateInBatches(
            $this->eligible($retainDays, $held, $now)->select(['l.id']),
            'pos_sale_lines',
            'l.id',
            $batch,
            static function ($rows): void {
                DB::table('pos_sale_lines')->whereIn('id', $rows->pluck('id')->all())->update([
                    'discount_reference_enc' => null,
                ]);
            },
        );

        return new DisposalResult($count, 'anonymize');
    }

    private function eligible(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): Builder
    {
        return DB::table('pos_sale_lines as l')
            ->join('pos_sales as s', 's.id', '=', 'l.sale_id')
            ->where('s.completed_at', '<=', $now->modify("-{$retainDays} days")->format('Y-m-d H:i:s.u'))
            ->whereNotNull('l.discount_reference_enc')
            ->whereNotIn('s.ulid', $held->ulids('sale'));
    }
}
