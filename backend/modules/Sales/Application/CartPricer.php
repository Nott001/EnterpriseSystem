<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\PricedItem;
use Modules\Catalog\Contracts\PublishedProfile;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Sales\Domain\PanDetector;
use Modules\Sales\Domain\Pricing\Cart;
use Modules\Sales\Domain\Pricing\CartLine;
use Modules\Sales\Domain\Pricing\LineDiscount;
use Modules\Sales\Domain\Pricing\SaleCalculator;
use Modules\Sales\Domain\Pricing\Tender;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * Prices a cart on the server (VAL-07): every line from the profile's **current** published version (ADR 030
 * item 2), discounts as that version publishes them, payments against the profile's methods, and the totals from
 * the same calculator the POS page runs. Nothing the client computed is trusted.
 *
 * @phpstan-type LineInput array{product_id: string, page_id?: string|null, modifier_option_ids?: list<string>, qty: int, discount_code?: string|null, reference?: string|null}
 * @phpstan-type PaymentInput array{method: string, amount_centavos: int, provider?: string|null, reference_no?: string|null, card_brand?: string|null, card_last4?: string|null}
 */
final readonly class CartPricer
{
    public function __construct(private CatalogReader $catalog) {}

    /**
     * @param  list<LineInput>  $lines
     * @param  list<PaymentInput>|null  $payments
     */
    public function price(TerminalSummary $terminal, string $profileUlid, array $lines, ?array $payments): PricedCart
    {
        $profile = $this->profile($terminal, $profileUlid);
        if ($lines === []) {
            throw new DomainRuleViolation('CART_EMPTY', 'Add at least one item.');
        }
        if (count($lines) > SaleCalculator::MAX_LINES) {
            throw new DomainRuleViolation('CART_TOO_LARGE', 'A sale can have at most '.SaleCalculator::MAX_LINES.' lines.');
        }

        $items = $qtys = $discounts = $references = $cartLines = [];
        foreach ($lines as $i => $line) {
            $item = $this->item($profile, $line, $i);
            $discount = null;
            $code = isset($line['discount_code']) && $line['discount_code'] !== '' ? $line['discount_code'] : null;
            if ($code !== null) {
                $discount = $this->catalog->discountType($profile->id, $profile->version, $code);
                if ($discount === null || ! $discount->active) {
                    throw self::at('DISCOUNT_NOT_ALLOWED', "This POS doesn't offer the {$code} discount.", "lines.{$i}.discount_code", ['line' => $i]);
                }
            }
            $reference = $discount !== null && $discount->requiresReference ? trim((string) ($line['reference'] ?? '')) : '';
            $reference = $reference === '' ? null : $reference;
            self::clean(["lines.{$i}.reference" => $reference]);

            $items[] = $item;
            $qtys[] = $line['qty'];
            $discounts[] = $discount;
            $references[] = $reference;
            $cartLines[] = new CartLine(
                $item->type === 'bundle' ? 'bundle' : 'item', $item->basePriceCentavos, array_map(fn (array $m) => $m['price_delta_centavos'], $item->modifiers),
                $line['qty'], $item->discountEligible, $item->bundleDiscountPpm,
                $discount === null ? null : new LineDiscount($discount->code, $discount->kind, $discount->ratePpm, $discount->requiresReference), $reference,
            );
        }

        $tenders = null;
        $cleanPayments = [];
        if ($payments !== null) {
            $tenders = [];
            foreach ($payments as $i => $payment) {
                $cleanPayments[] = $this->payment($profile, $payment, $i);
                $tenders[] = new Tender($payment['method'], $payment['amount_centavos']);
            }
        }

        try {
            $totals = SaleCalculator::calculate(new Cart($profile->taxMode, $profile->vatPpm, $cartLines, $tenders));
        } catch (DomainRuleViolation $e) {
            $context = $e->context();
            $field = isset($context['line']) ? 'lines.'.$context['line'] : (isset($context['payment']) ? 'payments.'.$context['payment'] : null);
            throw $field === null ? $e : self::at($e->errorCode(), $e->getMessage(), $field, $context);
        }

        return new PricedCart($profile, $items, $qtys, $discounts, $references, $cleanPayments, $totals);
    }

    private function profile(TerminalSummary $terminal, string $profileUlid): PublishedProfile
    {
        $onTerminal = in_array($profileUlid, array_column($terminal->profiles, 'id'), true);
        $profile = $onTerminal ? $this->catalog->publishedProfile($profileUlid) : null;

        return $profile ?? throw self::at('PROFILE_NOT_AVAILABLE', 'This POS layout is not available on this terminal. Reload the POS.', 'profile_id');
    }

    /** @param LineInput $line */
    private function item(PublishedProfile $profile, array $line, int $i): PricedItem
    {
        try {
            $item = $this->catalog->priceLine($profile->id, $profile->version, $line['product_id'], array_values($line['modifier_option_ids'] ?? []), $line['page_id'] ?? null);
        } catch (DomainRuleViolation $e) {
            if ($e->errorCode() === 'CATALOG_ITEM_NOT_IN_VERSION') {
                throw self::at('ITEM_NOT_IN_VERSION', 'An item is no longer on the POS layout. Reload the POS.', "lines.{$i}.product_id", ['line' => $i, 'profile_version' => $profile->version]);
            }
            throw self::at($e->errorCode(), $e->getMessage(), "lines.{$i}.modifier_option_ids", ['line' => $i]);
        }
        if (! $item->active) {
            throw self::at('ITEM_NOT_IN_VERSION', "{$item->name} is not available. Remove it from the cart.", "lines.{$i}.product_id", ['line' => $i, 'profile_version' => $profile->version]);
        }

        return $item;
    }

    /**
     * @param  PaymentInput  $payment
     * @return array{method: string, amount_centavos: int, provider: ?string, reference_no: ?string, card_brand: ?string, card_last4: ?string}
     */
    private function payment(PublishedProfile $profile, array $payment, int $i): array
    {
        if (! in_array($payment['method'], $profile->paymentMethods, true)) {
            throw self::at('PAYMENT_INVALID', "This POS doesn't take {$payment['method']} payments.", "payments.{$i}.method", ['payment' => $i]);
        }
        $blank = fn (?string $v): ?string => $v === null || trim($v) === '' ? null : trim($v);
        $clean = [
            'method' => $payment['method'], 'amount_centavos' => $payment['amount_centavos'],
            'provider' => $blank($payment['provider'] ?? null), 'reference_no' => $blank($payment['reference_no'] ?? null),
            'card_brand' => $blank($payment['card_brand'] ?? null), 'card_last4' => $blank($payment['card_last4'] ?? null),
        ];
        self::clean(["payments.{$i}.reference_no" => $clean['reference_no'], "payments.{$i}.provider" => $clean['provider']]);

        return $clean;
    }

    /** @param array<string, ?string> $fields */
    private static function clean(array $fields): void
    {
        PanDetector::assertClean($fields);
    }

    /** @param array<string, mixed> $context */
    private static function at(string $code, string $message, string $field, array $context = []): DomainRuleViolation
    {
        return new DomainRuleViolation($code, $message, $context + ['field' => $field, 'errors' => [$field => [$message]]]);
    }
}
