<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Sales\Application\CartPricer;
use Modules\Sales\Application\ReceiptBuilder;
use Modules\Sales\Application\Refunds;
use Modules\Sales\Application\SaleQueries;
use Modules\Sales\Application\Sales;
use Modules\Sales\Application\Voids;
use Modules\Sales\Http\Requests\QuoteRequest;
use Modules\Sales\Http\Requests\RefundRequest;
use Modules\Sales\Http\Requests\SaleRequest;
use Modules\Sales\Http\Requests\VoidRequest;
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
        private readonly Voids $voids,
        private readonly Refunds $refunds,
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

    public function void(VoidRequest $request, string $sale): JsonResponse
    {
        /** @var array{reason: string, authorization_id?: string|null} $input */
        $input = $request->validated();
        $record = $this->voids->void($sale, $input['reason'], $input['authorization_id'] ?? null);

        return self::one($this->receipts->build($record, false));
    }

    public function refund(RefundRequest $request, string $sale): JsonResponse
    {
        /** @var array{lines: list<array{line_no: int, qty: int}>, method: string, reference_no?: string|null, reason: string, authorization_id?: string|null} $input */
        $input = $request->validated();
        $result = $this->refunds->refund($sale, $input['lines'], $input['method'], $input['reference_no'] ?? null, $input['reason'], $input['authorization_id'] ?? null);
        $refund = $result['refund'];

        return self::one([
            'id' => $refund->ulid, 'sale_id' => $result['sale']->ulid, 'sale_status' => $result['sale']->status, 'method' => $refund->method,
            'reference_no' => $refund->reference_no, 'amount_centavos' => $refund->amount_centavos, 'reason' => $refund->reason,
            'refunded_at' => SalesPresenter::iso($refund->refunded_at), 'lines' => $result['lines'],
        ], 201);
    }

    public function receipt(Request $request, string $sale): JsonResponse
    {
        $reprint = in_array($request->query('reprint'), ['1', 'true'], true);

        return self::one($this->receipts->build($this->queries->forReceipt($sale, $reprint), $reprint));
    }
}
