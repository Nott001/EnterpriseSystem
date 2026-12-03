<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Reports;

use Modules\Reporting\Domain\BusinessDate;
use Modules\Reporting\Domain\DateRange;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Domain\Clock;

/**
 * A report request: the 02 §2 list parameters plus the date range in filter[preset], filter[from] and filter[to]
 * (business dates). Report filters stay in $filters; the range filters are taken out.
 */
final readonly class ReportQuery
{
    public const RANGE_FILTERS = ['preset', 'from', 'to'];

    /**
     * @param  array<string, string>  $filters
     * @param  list<array{field: string, dir: 'asc'|'desc'}>  $sort
     */
    public function __construct(
        public ?DateRange $range,
        public array $filters,
        public array $sort,
        public int $pageNumber,
        public int $pageSize,
    ) {}

    /**
     * @param  array<array-key, mixed>  $raw  The query string.
     * @param  list<string>  $sortable
     * @param  list<string>  $filterable  Report filters, without the range ones.
     */
    public static function from(array $raw, array $sortable, array $filterable, Clock $clock, bool $ranged = true, ?string $defaultSort = null, string $defaultPreset = 'this_month'): self
    {
        $list = ListQuery::fromArray($raw, new ListQuerySpec($sortable, $ranged ? [...$filterable, ...self::RANGE_FILTERS] : $filterable, $defaultSort));
        $filters = $list->filters;
        $range = null;
        if ($ranged) {
            $range = DateRange::resolve($filters['preset'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null, self::today($clock), $defaultPreset);
            $filters = array_diff_key($filters, array_flip(self::RANGE_FILTERS));
        }

        return new self($range, $filters, $list->sort, $list->pageNumber, $list->pageSize);
    }

    public static function today(Clock $clock): string
    {
        return BusinessDate::of($clock->now()->format(DATE_ATOM), (string) config('reporting.timezone'));
    }

    /** @return array{0: string, 1: string} The range as [from, to) ISO 8601 UTC. */
    public function utcBounds(): array
    {
        if ($this->range === null) {
            throw new \LogicException('This report has no date range.');
        }

        return BusinessDate::utcBounds($this->range->from, $this->range->to, (string) config('reporting.timezone'));
    }

    /**
     * @param  array<string, int>  $totals
     * @return array{page: array{number: int, size: int, total: int, total_pages: int}, totals: array<string, int>, range?: array{preset: string, from: string, to: string}}
     */
    public function meta(int $total, array $totals): array
    {
        $meta = ['page' => [
            'number' => $this->pageNumber, 'size' => $this->pageSize, 'total' => $total,
            'total_pages' => $total === 0 ? 0 : intdiv($total - 1, $this->pageSize) + 1,
        ], 'totals' => $totals];
        if ($this->range !== null) {
            $meta['range'] = ['preset' => $this->range->preset, 'from' => $this->range->from, 'to' => $this->range->to];
        }

        return $meta;
    }
}
