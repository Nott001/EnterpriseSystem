<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Domain\DateRange;
use Modules\Shared\Domain\Clock;

/**
 * A report endpoint as an export: the same query parameters as the screen, read page by page through the same
 * report code, so a file always matches the screen (and its scope).
 */
final readonly class ReportExport implements ExportDefinition
{
    private const PAGE = 100;

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $columns
     * @param  array<string, list<string>>  $sensitive  Column => permissions that reveal it.
     * @param  list<string>  $sortable
     * @param  list<string>  $filters
     * @param  list<string>  $extra  Plain query parameters the report takes (run_id, month …).
     * @param  \Closure(ReportQuery, array<string, mixed>, ExportScope, list<string>): array{rows: list<array<string, mixed>>, total: int, totals: array<string, int>}  $runner
     */
    public function __construct(
        private string $key,
        private array $permissions,
        private array $columns,
        private array $sensitive,
        private array $sortable,
        private array $filters,
        private bool $ranged,
        private array $extra,
        private \Closure $runner,
        private Clock $clock,
        private string $defaultPreset = 'this_month',
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function permissions(): array
    {
        return $this->permissions;
    }

    public function normalize(array $params): array
    {
        $query = $this->query($params, 1, 1);
        $clean = array_intersect_key($params, array_flip(['filter', 'sort', ...$this->extra]));
        if ($query->range instanceof DateRange) {
            $filter = is_array($clean['filter'] ?? null) ? $clean['filter'] : [];
            unset($filter['preset']);
            $clean['filter'] = ['from' => $query->range->from, 'to' => $query->range->to] + $filter;
        }
        // The runner validates the plain parameters (a missing run_id, a bad month); a run of one row does that.
        ($this->runner)($query, $clean, new ExportScope('', '', [], []), []);

        return $clean;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function defaultColumns(): array
    {
        return array_values(array_diff($this->columns, array_keys($this->sensitive)));
    }

    public function revealPermissions(string $column): array
    {
        return $this->sensitive[$column] ?? [];
    }

    public function count(array $params, ExportScope $scope): int
    {
        return ($this->runner)($this->query($params, 1, 1), $params, $scope, [])['total'];
    }

    public function each(array $params, ExportScope $scope, array $columns, callable $onRow): void
    {
        // Stops at the first short page, and never reads past the total the first page reported.
        for ($page = 1, $pages = 1; $page <= $pages; $page++) {
            $result = ($this->runner)($this->query($params, $page, self::PAGE), $params, $scope, $columns);
            $pages = max(1, intdiv($result['total'] + self::PAGE - 1, self::PAGE));
            foreach ($result['rows'] as $row) {
                $onRow(self::flatten($row));
            }
            if (count($result['rows']) < self::PAGE) {
                return;
            }
        }
    }

    /** @param array<string, mixed> $params */
    private function query(array $params, int $page, int $size): ReportQuery
    {
        $raw = array_intersect_key($params, array_flip(['filter', 'sort'])) + ['page' => ['number' => (string) $page, 'size' => (string) $size]];

        return ReportQuery::from($raw, $this->sortable, $this->filters, $this->clock, $this->ranged, defaultPreset: $this->defaultPreset);
    }

    /**
     * Nested values become columns of their own: government_ids.sss becomes sss_masked, government_ids_plain.sss
     * becomes sss; lists are joined.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function flatten(array $row): array
    {
        foreach (['government_ids' => '_masked', 'government_ids_plain' => ''] as $key => $suffix) {
            if (is_array($row[$key] ?? null)) {
                foreach ($row[$key] as $id => $value) {
                    $row[$id.$suffix] = $value;
                }
                unset($row[$key]);
            }
        }

        return $row;
    }
}
