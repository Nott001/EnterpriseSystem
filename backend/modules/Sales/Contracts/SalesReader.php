<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts;

/**
 * What other modules may read from Sales (spec 09 §10), for Reporting (spec 11): sales with lines and payments,
 * refunds, and shifts with their readings. Lists are keyset-paged by ULID (time-ordered): pass the last ULID seen
 * as $after. $fromUtc and $toUtc are ISO 8601 times; the range is [from, to).
 */
interface SalesReader
{
    public function sale(string $saleUlid): ?SaleView;

    /** @return list<SaleView> Sales completed in the range, voided ones included (check status). */
    public function sales(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array;

    /** @return list<array{id: string, sale_id: string, shift_id: string, method: string, amount_centavos: int, refunded_at: string, lines: list<array{line_no: int, qty: int, amount_centavos: int}>}> */
    public function refunds(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array;

    /** @return ?array{id: string, sale_id: string, shift_id: string, method: string, amount_centavos: int, refunded_at: string, lines: list<array{line_no: int, qty: int, amount_centavos: int}>} */
    public function refund(string $refundUlid): ?array;

    /**
     * Totals for the reconciliation job (spec 11 §2): sales completed in the range and not voided, voids of sales
     * completed in the range, and refunds made in the range.
     *
     * @return array{sale_count: int, gross_centavos: int, discount_centavos: int, net_centavos: int, void_count: int, refund_count: int, refund_centavos: int}
     */
    public function totals(string $fromUtc, string $toUtc): array;

    /**
     * @param  ?list<string>  $terminalUlids  Null means every terminal.
     * @return list<ShiftView> Open shifts, oldest first, without readings.
     */
    public function openShifts(?array $terminalUlids): array;

    /**
     * The Sales List: one row per sale (voided ones included) with its payment methods. Sort: completed_at,
     * receipt_no, amount_due_centavos. Totals: count, qty, gross_centavos, discount_centavos, net_centavos.
     */
    public function transactions(SalesQuery $query): SalesPage;

    /**
     * Voids (by voided_at) and refunds (by refunded_at) in the range, newest first, with reason, cashier and the
     * authorizing supervisor's ULID. Totals: void_count, void_centavos, refund_count, refund_centavos.
     */
    public function voidsAndRefunds(SalesQuery $query): SalesPage;

    /** X and Z readings generated in the range, newest first, with the shift's cash figures. Totals: count, variance_centavos (Z only). */
    public function readings(SalesQuery $query): SalesPage;

    /** Payments of sales completed in the range and not voided, with provider and reference. Totals: count, amount_centavos. */
    public function paymentReferences(SalesQuery $query): SalesPage;

    /**
     * Discounted lines of sales completed in the range and not voided. Reference numbers are masked
     * ("•••-•••-123") unless $revealReferences. Totals: line_count, discount_centavos, vat_exempt_centavos.
     */
    public function discountLines(SalesQuery $query, bool $revealReferences): SalesPage;

    /**
     * Sales completed in the range and not voided, by weekday (1 = Monday … 7 = Sunday) and hour in $timezone.
     *
     * @param  ?list<string>  $terminalUlids
     * @return list<array{weekday: int, hour: int, sale_count: int, net_centavos: int}>
     */
    public function hourly(string $fromUtc, string $toUtc, ?array $terminalUlids, string $timezone): array;

    public function shift(string $shiftUlid): ?ShiftView;

    /** @return list<ShiftView> Shifts opened in the range. */
    public function shifts(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array;
}
