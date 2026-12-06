<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Support\Facades\DB;
use Modules\Sales\Contracts\Events\RefundIssued;
use Modules\Sales\Domain\PanDetector;
use Modules\Sales\Domain\Pricing\SaleCalculator;
use Modules\Sales\Infrastructure\Persistence\RefundRecord;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Refunds (spec 09 §5, §3.6, ADR 030 item 9): at the sale's terminal, within `pos.refund_window_days` of the sale,
 * full or partial by line quantity, with a reason and a supervisor authorization. Each line's refunds sum to its
 * net exactly. Cash comes out of the terminal's open shift; a non-cash refund uses one of the sale's own non-cash
 * methods with a reference. Every refund is recorded against the terminal's open shift.
 */
final readonly class Refunds
{
    public function __construct(
        private PosSession $session,
        private Authorizations $authorizations,
        private TransactionManager $transactions,
        private SalesAudit $audit,
        private EventBus $events,
        private SettingsReader $settings,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    /**
     * @param  list<array{line_no: int, qty: int}>  $lines
     * @return array{refund: RefundRecord, sale: SaleRecord, lines: list<array{line_no: int, qty: int, amount_centavos: int}>}
     */
    public function refund(string $saleUlid, array $lines, string $method, ?string $referenceNo, string $reason, ?string $authorizationUlid): array
    {
        $terminal = $this->session->terminal();
        $sale = SaleRecord::query()->where('ulid', $saleUlid)->where('terminal_ulid', $terminal->id)->first() ?? throw SalesErrors::saleNotFound();
        $reason = trim($reason);
        $referenceNo = $referenceNo === null || trim($referenceNo) === '' ? null : trim($referenceNo);
        PanDetector::assertClean(['reason' => $reason, 'reference_no' => $referenceNo]);
        if (count(array_unique(array_column($lines, 'line_no'))) !== count($lines)) {
            throw SalesErrors::field('VALIDATION_FAILED', 'lines', 'List each line once.');
        }

        return $this->transactions->run(function () use ($sale, $terminal, $lines, $method, $referenceNo, $reason, $authorizationUlid): array {
            $locked = SaleRecord::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['completed', 'partially_refunded'], true)) {
                throw new Conflict('SALE_NOT_REFUNDABLE', $locked->status === 'voided' ? 'A voided sale can\'t be refunded.' : 'This sale is already fully refunded.');
            }
            $days = (int) $this->settings->get('pos', 'refund_window_days');
            $now = $this->clock->now();
            $completed = new \DateTimeImmutable($locked->completed_at, new \DateTimeZone('UTC'));
            if ($now->getTimestamp() - $completed->getTimestamp() > $days * 86_400) {
                throw new DomainRuleViolation('REFUND_WINDOW_EXPIRED', "Refunds are allowed up to {$days} day(s) after the sale.");
            }
            $shift = ShiftRecord::query()->where('terminal_ulid', $terminal->id)->where('status', 'open')->sharedLock()->first() ?? throw SalesErrors::noOpenShift();
            $saleLines = DB::table('pos_sale_lines')->where('sale_id', $locked->id)->lockForUpdate()->get()->keyBy('line_no');
            $refunded = DB::table('pos_refund_lines as rl')->join('pos_sale_lines as l', 'l.id', '=', 'rl.sale_line_id')->where('l.sale_id', $locked->id)
                ->groupBy('rl.sale_line_id')->selectRaw('rl.sale_line_id, SUM(rl.amount_centavos) AS amount')->pluck('amount', 'sale_line_id');
            $out = [];
            $total = 0;
            foreach ($lines as $i => $line) {
                $row = $saleLines[$line['line_no']] ?? throw SalesErrors::field('VALIDATION_FAILED', "lines.{$i}.line_no", 'This sale has no such line.');
                try {
                    $amount = SaleCalculator::refundAmount((int) $row->line_net_centavos, (int) $row->qty, (int) $row->refunded_qty, (int) ($refunded[$row->id] ?? 0), $line['qty']);
                } catch (DomainRuleViolation $e) {
                    throw SalesErrors::field($e->errorCode(), "lines.{$i}.qty", $e->getMessage());
                }
                $out[] = ['line' => $row, 'qty' => $line['qty'], 'amount' => $amount];
                $total += $amount;
            }
            if ($total < 1) {
                throw SalesErrors::field('VALIDATION_FAILED', 'lines', 'These lines have nothing left to refund.');
            }
            $this->assertMethod($locked, $method, $referenceNo, $total);
            $supervisor = $this->authorizations->consume($authorizationUlid, 'refund', 'sale', $locked->id, $terminal->id);
            $at = $now->format('Y-m-d H:i:s.u');
            $user = $this->session->user();

            $refund = new RefundRecord;
            $refund->ulid = $this->ulids->generate()->value;
            $refund->sale_id = $locked->id;
            $refund->shift_id = $shift->id;
            $refund->method = $method;
            $refund->reference_no = $method === 'CASH' ? null : $referenceNo;
            $refund->amount_centavos = $total;
            $refund->reason = mb_substr($reason, 0, 255);
            $refund->authorized_by = $supervisor;
            $refund->created_by = $user->ulid;
            $refund->refunded_at = $at;
            $refund->save();

            foreach ($out as $o) {
                DB::table('pos_refund_lines')->insert(['refund_id' => $refund->id, 'sale_line_id' => $o['line']->id, 'qty' => $o['qty'], 'amount_centavos' => $o['amount']]);
                DB::table('pos_sale_lines')->where('id', $o['line']->id)->increment('refunded_qty', $o['qty']);
            }
            if ($method === 'CASH') {
                DB::table('pos_cash_movements')->insert([
                    'shift_id' => $shift->id, 'type' => 'refund_out', 'amount_centavos' => $total, 'sale_id' => $locked->id,
                    'reason' => $refund->reason, 'created_by' => $user->ulid, 'occurred_at' => $at,
                ]);
            }
            $remaining = (int) DB::table('pos_sale_lines')->where('sale_id', $locked->id)->sum(DB::raw('qty - refunded_qty'));
            $before = $locked->status;
            $locked->status = $remaining === 0 ? 'refunded' : 'partially_refunded';
            $locked->save();

            $this->audit->record('pos.sale.refunded', SalesAudit::SALE, $locked->ulid, ['status' => $before], [
                'status' => $locked->status, 'refund' => $refund->ulid, 'method' => $method, 'amount_centavos' => $total, 'authorized_by' => $supervisor,
            ], $reason);
            $event = new RefundIssued($this->ulids->generate(), $now, $refund->ulid, $locked->ulid, $terminal->id, $method, $total, $supervisor);
            $this->transactions->afterCommit(fn () => $this->events->publish($event));

            return [
                'refund' => $refund, 'sale' => $locked,
                'lines' => array_map(fn (array $o) => ['line_no' => (int) $o['line']->line_no, 'qty' => $o['qty'], 'amount_centavos' => $o['amount']], $out),
            ];
        });
    }

    private function assertMethod(SaleRecord $sale, string $method, ?string $referenceNo, int $amount): void
    {
        if ($method === 'CASH') {
            return;
        }
        $paidByMethod = (int) DB::table('pos_payments')->where('sale_id', $sale->id)->where('method', $method)->sum('amount_centavos');
        if ($paidByMethod === 0) {
            throw SalesErrors::field('VALIDATION_FAILED', 'method', 'Refund in cash or with a method the customer paid with.');
        }
        if ($referenceNo === null) {
            throw SalesErrors::field('VALIDATION_FAILED', 'reference_no', 'Enter the reference of the card or e-wallet refund.');
        }
        $alreadyRefunded = (int) DB::table('pos_refunds')->where('sale_id', $sale->id)->where('method', $method)->sum('amount_centavos');
        if ($alreadyRefunded + $amount > $paidByMethod) {
            throw SalesErrors::field('REFUND_EXCEEDS_METHOD_PAID', 'method', 'The refund is more than the amount originally paid with this method. Choose cash or another eligible method.');
        }
    }
}
