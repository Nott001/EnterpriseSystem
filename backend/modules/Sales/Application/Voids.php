<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Support\Facades\DB;
use Modules\Sales\Contracts\Events\SaleVoided;
use Modules\Sales\Domain\PanDetector;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Voids (spec 09 §5): the whole sale, at its terminal, while its shift is still open, with a reason and a
 * supervisor authorization for that sale. The sale becomes `voided` (never deleted) and the cash it put in the
 * drawer goes back out of the ledger (`void_out`).
 */
final readonly class Voids
{
    public function __construct(
        private PosSession $session,
        private Authorizations $authorizations,
        private TransactionManager $transactions,
        private SalesAudit $audit,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    public function void(string $saleUlid, string $reason, ?string $authorizationUlid): SaleRecord
    {
        $terminal = $this->session->terminal();
        $sale = SaleRecord::query()->where('ulid', $saleUlid)->where('terminal_ulid', $terminal->id)->first() ?? throw SalesErrors::saleNotFound();
        $reason = trim($reason);
        PanDetector::assertClean(['reason' => $reason]);

        return $this->transactions->run(function () use ($sale, $terminal, $reason, $authorizationUlid): SaleRecord {
            $locked = SaleRecord::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'completed') {
                throw new Conflict('SALE_NOT_VOIDABLE', $locked->status === 'voided' ? 'This sale is already voided.' : 'A refunded sale can\'t be voided.');
            }
            $shift = ShiftRecord::query()->whereKey($locked->shift_id)->sharedLock()->firstOrFail();
            if ($shift->status !== 'open') {
                throw new DomainRuleViolation('VOID_NOT_SAME_SHIFT', 'Only sales of the open shift can be voided. Refund it instead.');
            }
            $supervisor = $this->authorizations->consume($authorizationUlid, 'void', 'sale', $locked->id, $terminal->id);

            $now = $this->clock->now();
            $at = $now->format('Y-m-d H:i:s.u');
            $cashKept = (int) DB::table('pos_cash_movements')->where('sale_id', $locked->id)->where('type', 'sale_in')->sum('amount_centavos')
                - (int) DB::table('pos_cash_movements')->where('sale_id', $locked->id)->where('type', 'change_out')->sum('amount_centavos');
            if ($cashKept > 0) {
                DB::table('pos_cash_movements')->insert([
                    'shift_id' => $shift->id, 'type' => 'void_out', 'amount_centavos' => $cashKept, 'sale_id' => $locked->id,
                    'reason' => mb_substr($reason, 0, 255), 'created_by' => $this->session->user()->ulid, 'occurred_at' => $at,
                ]);
            }
            $locked->status = 'voided';
            $locked->voided_at = $at;
            $locked->void_reason = mb_substr($reason, 0, 255);
            $locked->void_authorized_by = $supervisor;
            $locked->save();

            $this->audit->record('pos.sale.voided', SalesAudit::SALE, $locked->ulid, ['status' => 'completed'],
                ['status' => 'voided', 'receipt_no' => $locked->receipt_no, 'amount_due_centavos' => $locked->amount_due_centavos, 'authorized_by' => $supervisor], $reason);
            $event = new SaleVoided($this->ulids->generate(), $now, $locked->ulid, $locked->receipt_no, $terminal->id, $locked->amount_due_centavos, $supervisor);
            $this->transactions->afterCommit(fn () => $this->events->publish($event));

            return $locked;
        });
    }
}
