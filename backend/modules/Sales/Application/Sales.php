<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Contracts\Events\SaleCompleted;
use Modules\Sales\Domain\ReceiptNumber;
use Modules\Sales\Infrastructure\Persistence\ReceiptCounter;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Quotes and completed sales (spec 09 §2 steps 6–8). A sale needs the cashier's own open shift on the session
 * terminal. The server re-prices the cart; when its total differs from the client's expected amount the sale is
 * refused with 409 PRICE_CHANGED and the server quote. The receipt number comes from a row-locked counter inside
 * the sale transaction (no duplicates, no gaps); the discount reference is stored encrypted (CRY-03).
 *
 * @phpstan-import-type LineInput from CartPricer
 * @phpstan-import-type PaymentInput from CartPricer
 */
final readonly class Sales
{
    public function __construct(
        private PosSession $session,
        private CartPricer $pricer,
        private ReceiptCounter $counter,
        private TransactionManager $transactions,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    /**
     * @param  list<LineInput>  $lines
     * @param  list<PaymentInput>|null  $payments
     */
    public function quote(string $profileUlid, array $lines, ?array $payments): PricedCart
    {
        return $this->pricer->price($this->session->terminal(), $profileUlid, $lines, $payments);
    }

    /**
     * @param  list<LineInput>  $lines
     * @param  list<PaymentInput>  $payments
     */
    public function complete(string $profileUlid, array $lines, array $payments, int $expectedAmountDue): SaleRecord
    {
        $terminal = $this->session->terminal();
        $user = $this->session->user();
        $shift = ShiftRecord::query()->where('terminal_ulid', $terminal->id)->where('status', 'open')->first() ?? throw SalesErrors::noOpenShift();
        if ($shift->cashier_user_ulid !== $user->ulid) {
            throw SalesErrors::notYourShift();
        }

        $cart = $this->pricer->price($terminal, $profileUlid, $lines, $payments);
        if ($cart->totals->amountDueCentavos !== $expectedAmountDue) {
            throw new Conflict('PRICE_CHANGED', 'Prices changed since the POS loaded. Check the new total with the customer.', [
                'extensions' => ['quote' => $cart->quote()],
            ]);
        }
        $payment = $cart->totals->payment ?? throw new \LogicException('A sale is priced with its payments.');

        return $this->transactions->run(function () use ($terminal, $user, $shift, $cart, $payment): SaleRecord {
            // A shared lock: sales on the terminal go on together, and closing the shift waits for them.
            $open = ShiftRecord::query()->whereKey($shift->id)->sharedLock()->value('status');
            if ($open !== 'open') {
                throw SalesErrors::noOpenShift();
            }
            $seq = $this->counter->next($terminal->id);

            $now = $this->clock->now();
            $at = $now->format('Y-m-d H:i:s.u');
            $t = $cart->totals;
            $sale = new SaleRecord;
            $sale->ulid = $this->ulids->generate()->value;
            $sale->receipt_no = ReceiptNumber::format($terminal->code, $seq);
            $sale->terminal_ulid = $terminal->id;
            $sale->terminal_code = $terminal->code;
            $sale->shift_id = $shift->id;
            $sale->cashier_user_ulid = $user->ulid;
            $sale->cashier_name = mb_substr($user->displayName, 0, 100);
            $sale->profile_ulid = $cart->profile->id;
            $sale->profile_name = mb_substr($cart->profile->name, 0, 100);
            $sale->profile_version = $cart->profile->version;
            $sale->tax_mode = $cart->profile->taxMode;
            $sale->vat_ppm = $cart->profile->vatPpm;
            $sale->total_qty = $t->totalQty;
            $sale->gross_total_centavos = $t->grossTotalCentavos;
            $sale->discount_total_centavos = $t->discountTotalCentavos;
            $sale->amount_due_centavos = $t->amountDueCentavos;
            $sale->vatable_sales_centavos = $t->vatableSalesCentavos;
            $sale->vat_amount_centavos = $t->vatAmountCentavos;
            $sale->vat_exempt_sales_centavos = $t->vatExemptSalesCentavos;
            $sale->paid_total_centavos = $payment->paidTotalCentavos();
            $sale->change_centavos = $payment->changeCentavos;
            $sale->status = 'completed';
            $sale->completed_at = $at;
            $sale->save();

            foreach ($cart->items as $i => $item) {
                $line = $t->lines[$i];
                $discount = $cart->discounts[$i];
                $reference = $cart->references[$i];
                $lineId = DB::table('pos_sale_lines')->insertGetId([
                    'sale_id' => $sale->id, 'line_no' => $i + 1, 'product_ulid' => $item->productId, 'sku' => $item->sku,
                    'name' => mb_substr($item->name, 0, 150), 'page_name' => $item->pageName === '' ? null : mb_substr($item->pageName, 0, 64),
                    'attributes' => $item->receiptAttributes === [] ? null : json_encode($item->receiptAttributes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'unit_price_centavos' => $line->unitPriceCentavos, 'qty' => $cart->qtys[$i], 'line_gross_centavos' => $line->lineGrossCentavos,
                    'discount_code' => $discount?->code, 'discount_kind' => $line->discountKind,
                    'discount_rate_ppm' => $line->discountKind === 'bundle' ? (int) $item->bundleDiscountPpm : ($discount === null ? 0 : $discount->ratePpm),
                    'discount_centavos' => $line->discountCentavos, 'line_net_centavos' => $line->lineNetCentavos, 'vat_exempt' => $line->vatExempt,
                    'discount_reference_enc' => $reference === null ? null : Crypt::encryptString($reference), 'refunded_qty' => 0,
                ]);
                $modifiers = array_map(fn (array $m) => [
                    'line_id' => $lineId, 'option_ulid' => $m['option_id'], 'name' => mb_substr($m['name'], 0, 64), 'price_delta_centavos' => $m['price_delta_centavos'],
                ], $item->modifiers);
                if ($modifiers !== []) {
                    DB::table('pos_sale_line_modifiers')->insert($modifiers);
                }
            }
            DB::table('pos_payments')->insert(array_map(fn (array $p) => ['sale_id' => $sale->id] + $p, $cart->payments));

            $movements = [];
            if ($payment->paidCashCentavos > 0) {
                $movements[] = ['type' => 'sale_in', 'amount_centavos' => $payment->paidCashCentavos];
            }
            if ($payment->changeCentavos > 0) {
                $movements[] = ['type' => 'change_out', 'amount_centavos' => $payment->changeCentavos];
            }
            if ($movements !== []) {
                DB::table('pos_cash_movements')->insert(array_map(fn (array $m) => $m + [
                    'shift_id' => $shift->id, 'sale_id' => $sale->id, 'reason' => null, 'created_by' => $user->ulid, 'occurred_at' => $at,
                ], $movements));
            }

            $event = new SaleCompleted($this->ulids->generate(), $now, $sale->ulid, $sale->receipt_no, $terminal->id, $shift->ulid, $user->ulid,
                $cart->profile->id, $sale->amount_due_centavos, $at);
            $this->transactions->afterCommit(fn () => $this->events->publish($event));

            return $sale;
        });
    }
}
