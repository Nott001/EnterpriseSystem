<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Sales\Application\CartPricer;
use Modules\Sales\Application\ReceiptBuilder;
use Modules\Sales\Application\SaleQueries;
use Modules\Sales\Application\Sales;
use Modules\Sales\Http\Requests\QuoteRequest;
use Modules\Sales\Http\Requests\SaleRequest;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Shared\Application\ListQuery;

/**
 * Quotes, sales, receipts and the sale search (spec 09 §7, ADR 030 items 2 and 8).
 *
 * @phpstan-import-type LineInput from CartPricer
 * @phpstan-import-type PaymentInput from CartPricer
 */
final class SalesController
{
    use Responds;

    public function __construct(
        private readonly Sales $sales,
        private readonly SaleQueries $queries,
        private readonly ReceiptBuilder $receipts,
        private readonly SalesPresenter $presenter,
    ) {}

    public function quote(QuoteRequest $request): JsonResponse
    {
        /** @var array{profile_id: string, lines: list<LineInput>, payments?: list<PaymentInput>|null} $input */
        $input = $request->validated();

        return self::one($this->sales->quote($input['profile_id'], $input['lines'], $input['payments'] ?? null)->quote());
    }

    public function store(SaleRequest $request): JsonResponse
    {
        /** @var array{profile_id: string, lines: list<LineInput>, payments: list<PaymentInput>, expected_amount_due_centavos: int} $input */
        $input = $request->validated();
        $sale = $this->sales->complete($input['profile_id'], $input['lines'], $input['payments'], $input['expected_amount_due_centavos']);

        return self::one($this->receipts->build($sale, false), 201, '/api/v1/pos/sales/'.$sale->ulid);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $this->queries->search(ListQuery::fromArray($query, SaleQueries::spec()));
        /** @var list<SaleRecord> $items */
        $items = $page->items;

        return self::many(array_map(fn (SaleRecord $s) => $this->presenter->saleSummary($s), $items), $page->meta());
    }

    public function show(string $sale): JsonResponse
    {
        return self::one($this->receipts->build($this->queries->find($sale), false));
    }

    public function receipt(Request $request, string $sale): JsonResponse
    {
        $reprint = in_array($request->query('reprint'), ['1', 'true'], true);

        return self::one($this->receipts->build($this->queries->forReceipt($sale, $reprint), $reprint));
    }
}
