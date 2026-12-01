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

    public function shift(string $shiftUlid): ?ShiftView;

    /** @return list<ShiftView> Shifts opened in the range. */
    public function shifts(string $fromUtc, string $toUtc, ?string $after = null, int $limit = 200): array;
}
