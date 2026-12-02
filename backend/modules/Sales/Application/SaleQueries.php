<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Database\Eloquent\Builder;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

/**
 * Reading sales (spec 09 §7, ADR 030 item 8, ADR 035 item 10). A cashier (pos.sell) sees only the session
 * terminal's sales; a holder of reports.sales sees its assigned terminals' sales, and a holder of reports.sales_all
 * every terminal's. Everyone else gets 404, so sale IDs can't be probed (BOLA).
 */
final readonly class SaleQueries
{
    public const REPORTS = 'reports.sales';

    /** Every terminal's sales (ADR 035 item 10); reports.sales alone covers only the user's assigned terminals. */
    public const REPORTS_ALL = 'reports.sales_all';

    public function __construct(private PosSession $session, private SalesAudit $audit, private CatalogReader $catalog) {}

    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(['completed_at', 'receipt_no', 'amount_due_centavos'], ['from', 'to', 'terminal', 'status', 'shift'], '-completed_at');
    }

    public function find(string $saleUlid): SaleRecord
    {
        return $this->visible()->where('ulid', $saleUlid)->first() ?? throw SalesErrors::saleNotFound();
    }

    /** The sale for a receipt; a reprint is audited (spec 09 §7). */
    public function forReceipt(string $saleUlid, bool $reprint): SaleRecord
    {
        $sale = $this->find($saleUlid);
        if ($reprint) {
            $this->audit->record('pos.receipt.reprinted', SalesAudit::SALE, $sale->ulid, [], ['receipt_no' => $sale->receipt_no], outcome: AuditOutcome::Success);
        }

        return $sale;
    }

    /**
     * `q` is the start of a receipt number, or its sequence digits ("42" finds T01-00000042; at least 2 characters); `from`/`to` are ISO
     * 8601 times; `terminal` (a terminal ULID) only for reports.sales.
     */
    public function search(ListQuery $query): Paginator
    {
        $builder = $this->visible();
        if ($query->q !== null) {
            $q = trim($query->q);
            preg_match('/^\d{1,8}$/', $q) === 1
                ? $builder->where('receipt_no', 'like', '%-'.str_pad($q, 8, '0', STR_PAD_LEFT))
                : $builder->where('receipt_no', 'like', addcslashes(strtoupper($q), '\\%_').'%');
        }
        $f = $query->filters;
        foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
            if (isset($f[$key])) {
                $builder->where('completed_at', $op, self::time($f[$key], "filter[{$key}]"));
            }
        }
        if (isset($f['terminal'])) {
            if (! $this->session->can(self::REPORTS)) {
                throw self::invalid('filter[terminal]', 'filter[terminal] needs the sales reports permission.');
            }
            $scope = $this->reportScope();
            if ($scope !== null && ! in_array($f['terminal'], $scope, true)) {
                throw new Forbidden('TERMINAL_OUT_OF_SCOPE', 'You can see sales only for the terminals assigned to you.');
            }
            $builder->where('terminal_ulid', $f['terminal']);
        }
        if (isset($f['status'])) {
            if (! in_array($f['status'], ['completed', 'voided', 'partially_refunded', 'refunded'], true)) {
                throw self::invalid('filter[status]', 'filter[status] must be completed, voided, partially_refunded or refunded.');
            }
            $builder->where('status', $f['status']);
        }
        if (isset($f['shift'])) {
            $builder->whereIn('shift_id', fn ($q) => $q->select('id')->from('pos_shifts')->where('ulid', $f['shift']));
        }

        $total = (clone $builder)->count();
        foreach ($query->sort as ['field' => $field, 'dir' => $dir]) {
            $builder->orderBy($field, $dir);
        }
        $builder->orderBy('id', 'desc');

        return new Paginator(array_values($builder->forPage($query->pageNumber, $query->pageSize)->get()->all()), $query->pageNumber, $query->pageSize, $total);
    }

    /** @return Builder<SaleRecord> */
    private function visible(): Builder
    {
        $builder = SaleRecord::query();
        if (! $this->session->can(self::REPORTS)) {
            return $builder->where('terminal_ulid', $this->session->terminal()->id);
        }
        $scope = $this->reportScope();

        return $scope === null ? $builder : $builder->whereIn('terminal_ulid', $scope);
    }

    /** @return ?list<string> Null for every terminal, else the terminals assigned to the user (ADR 035 item 10). */
    private function reportScope(): ?array
    {
        if ($this->session->can(self::REPORTS_ALL)) {
            return null;
        }

        return array_map(fn ($t) => $t->id, $this->catalog->terminalsForUser($this->session->user()->ulid));
    }

    private static function time(string $value, string $parameter): string
    {
        try {
            $at = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw self::invalid($parameter, "{$parameter} must be an ISO 8601 date and time.");
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            throw self::invalid($parameter, "{$parameter} must be an ISO 8601 date and time.");
        }

        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private static function invalid(string $parameter, string $message): InvalidQueryParameter
    {
        return new InvalidQueryParameter('INVALID_QUERY_PARAMETER', $message, ['parameter' => $parameter]);
    }
}
