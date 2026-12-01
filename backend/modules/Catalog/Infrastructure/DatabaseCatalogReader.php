<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\DiscountTypeInfo;
use Modules\Catalog\Contracts\PricedItem;
use Modules\Catalog\Contracts\TerminalLayout;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Catalog\Domain\LinePricer;
use Modules\Catalog\Infrastructure\Persistence\ProfileVersionRecord;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

final class DatabaseCatalogReader implements CatalogReader
{
    public function layoutForTerminal(string $terminalUlid): ?TerminalLayout
    {
        $terminal = $this->terminal($terminalUlid);
        if ($terminal === null) {
            return null;
        }
        $rows = DB::table('cat_terminal_profiles as t')
            ->join('cat_terminals as term', 'term.id', '=', 't.terminal_id')
            ->join('cat_profiles as p', 'p.id', '=', 't.profile_id')
            ->join('cat_profile_versions as v', fn ($j) => $j->on('v.profile_id', '=', 'p.id')->on('v.version', '=', 'p.published_version'))
            ->where('term.ulid', $terminalUlid)->where('p.status', 'active')
            ->orderByDesc('t.is_default')->orderBy('p.name')
            ->get(['p.ulid', 'p.slug', 'p.name', 'v.version', 't.is_default', 'v.snapshot', 'v.snapshot_hash']);

        $profiles = [];
        $tag = [$terminal->id, $terminal->active];
        if ($terminal->active) {
            foreach ($rows as $row) {
                $profiles[] = [
                    'id' => (string) $row->ulid, 'slug' => (string) $row->slug, 'name' => (string) $row->name,
                    'version' => (int) $row->version, 'is_default' => (bool) $row->is_default,
                    'snapshot' => json_decode((string) $row->snapshot, true, 512, JSON_THROW_ON_ERROR),
                ];
                $tag[] = [(string) $row->ulid, (int) $row->version, (bool) $row->is_default];
            }
        }

        return new TerminalLayout($terminal, $profiles, '"'.substr(hash('sha256', json_encode($tag, JSON_THROW_ON_ERROR)), 0, 32).'"');
    }

    public function priceLine(string $profileUlid, int $version, string $productUlid, array $modifierOptionUlids): PricedItem
    {
        $snapshot = $this->snapshot($profileUlid, $version);
        $item = null;
        foreach ((array) ($snapshot['pages'] ?? []) as $page) {
            foreach ((array) $page['items'] as $candidate) {
                if ($candidate['product_id'] === $productUlid) {
                    $item = $candidate;
                    break 2;
                }
            }
        }
        if ($item === null) {
            throw new DomainRuleViolation('CATALOG_ITEM_NOT_IN_VERSION', 'This item is not on the published POS layout.');
        }
        $line = LinePricer::price($item, array_values($modifierOptionUlids));

        return new PricedItem($line->productId, $line->type, $line->sku, $line->name, $line->basePriceCentavos, $line->unitPriceCentavos,
            $line->bundleDiscountPpm, $line->discountEligible, $line->modifiers, $line->components);
    }

    public function discountType(string $profileUlid, int $version, string $code): ?DiscountTypeInfo
    {
        foreach ((array) ($this->snapshot($profileUlid, $version)['discount_types'] ?? []) as $type) {
            if ($type['code'] === $code) {
                return new DiscountTypeInfo($type['id'], $type['code'], $type['name'], $type['kind'], (int) $type['rate_ppm'], (bool) $type['requires_reference']);
            }
        }

        return null;
    }

    public function terminal(string $terminalUlid): ?TerminalSummary
    {
        return $this->summaries(DB::table('cat_terminals')->where('ulid', $terminalUlid))[0] ?? null;
    }

    public function terminalsForUser(string $userUlid): array
    {
        return $this->summaries(DB::table('cat_terminals')
            ->whereIn('id', fn ($q) => $q->select('terminal_id')->from('cat_terminal_users')->where('user_ulid', $userUlid)));
    }

    public function isAssigned(string $terminalUlid, string $userUlid): bool
    {
        return DB::table('cat_terminal_users as u')->join('cat_terminals as t', 't.id', '=', 'u.terminal_id')
            ->where('t.ulid', $terminalUlid)->where('u.user_ulid', $userUlid)->exists();
    }

    /** @return array<string, mixed> */
    private function snapshot(string $profileUlid, int $version): array
    {
        $record = ProfileVersionRecord::query()
            ->whereIn('profile_id', fn ($q) => $q->select('id')->from('cat_profiles')->where('ulid', $profileUlid))
            ->where('version', $version)->first();

        return $record === null ? throw new DomainRuleViolation('CATALOG_ITEM_NOT_IN_VERSION', 'This POS layout version does not exist.') : $record->snapshot;
    }

    /** @return list<TerminalSummary> */
    private function summaries(Builder $terminals): array
    {
        $rows = $terminals->orderBy('code')->get(['id', 'ulid', 'code', 'name', 'location', 'active']);
        $profiles = DB::table('cat_terminal_profiles as t')->join('cat_profiles as p', 'p.id', '=', 't.profile_id')
            ->whereIn('t.terminal_id', $rows->pluck('id')->all() ?: [0])->orderByDesc('t.is_default')->orderBy('p.name')
            ->get(['t.terminal_id', 'p.ulid', 'p.name', 't.is_default'])->groupBy('terminal_id');

        return array_values($rows->map(fn ($t) => new TerminalSummary(
            (string) $t->ulid, (string) $t->code, (string) $t->name, $t->location === null ? null : (string) $t->location, (bool) $t->active,
            array_values(($profiles[$t->id] ?? collect())->map(fn ($p) => ['id' => (string) $p->ulid, 'name' => (string) $p->name, 'is_default' => (bool) $p->is_default])->all()),
        ))->all());
    }
}
