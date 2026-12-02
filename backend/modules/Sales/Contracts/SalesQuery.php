<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts;

/**
 * A filtered, sorted, paged question about stored sales, for reports (spec 11 §3.3, ADR 035 item 9). Times are ISO
 * 8601; the range is [from, to). `terminalUlids` null means every terminal; an empty list means none (a supervisor
 * with no assigned terminals). The caller has already checked permissions and resolved the terminal scope.
 */
final readonly class SalesQuery
{
    /**
     * @param  ?list<string>  $terminalUlids
     * @param  list<array{field: string, dir: 'asc'|'desc'}>  $sort  Fields each method allows; others are ignored.
     */
    public function __construct(
        public string $fromUtc,
        public string $toUtc,
        public ?array $terminalUlids = null,
        public ?string $profileUlid = null,
        public ?string $cashierUserUlid = null,
        public ?string $productContains = null,
        public ?string $discountCode = null,
        public ?string $status = null,
        public ?string $receiptNo = null,
        public ?string $method = null,
        public array $sort = [],
        public int $pageNumber = 1,
        public int $pageSize = 25,
    ) {}

    public function noTerminals(): bool
    {
        return $this->terminalUlids === [];
    }
}
