<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Projections;

use Modules\Reporting\Domain\BusinessDate;
use Modules\Sales\Contracts\SalesReader;
use Modules\Sales\Contracts\SaleView;

/**
 * Projects one sales fact, once (ADR 035 items 4 and 5). Listeners and reporting:rebuild both come through here,
 * so the two produce the same rows.
 */
final readonly class SalesProjection
{
    public const COMPLETED = 'sales.completed';

    public const VOIDED = 'sales.voided';

    public const REFUNDED = 'sales.refunded';

    public function __construct(private SalesReader $sales, private ProcessedEvents $processed, private SalesProjectionStore $store) {}

    /** $sale saves a read when the caller already has the view (reporting:rebuild). */
    public function completed(string $saleUlid, ?SaleView $sale = null): void
    {
        $sale ??= $this->sales->sale($saleUlid) ?? throw new \RuntimeException("Sale {$saleUlid} not found.");
        $this->processed->once($saleUlid, self::COMPLETED, fn () => $this->store->add(SalesDay::completed($sale, self::date($sale->completedAt))));
    }

    /** @throws \RuntimeException While the sale's completion is not projected yet (the queue retries). */
    public function voided(string $saleUlid, ?SaleView $sale = null): void
    {
        if (! $this->processed->has($saleUlid, self::COMPLETED)) {
            throw new \RuntimeException("Sale {$saleUlid} is not projected yet.");
        }
        $sale ??= $this->sales->sale($saleUlid) ?? throw new \RuntimeException("Sale {$saleUlid} not found.");
        $this->processed->once($saleUlid, self::VOIDED, function () use ($sale): void {
            $delta = SalesDay::completed($sale, self::date($sale->completedAt));
            $this->store->subtract($delta);
            $this->store->raiseDaily($delta, SalesDay::voidCounters($sale));
        });
    }

    public function refunded(string $refundUlid): void
    {
        $refund = $this->sales->refund($refundUlid) ?? throw new \RuntimeException("Refund {$refundUlid} not found.");
        $sale = $this->sales->sale($refund['sale_id']) ?? throw new \RuntimeException("Sale {$refund['sale_id']} not found.");
        $this->processed->once($refundUlid, self::REFUNDED, fn () => $this->store->add(SalesDay::refunded($sale, $refund, self::date($refund['refunded_at']))));
    }

    public static function date(string $isoUtc): string
    {
        return BusinessDate::of($isoUtc, (string) config('reporting.timezone'));
    }
}
