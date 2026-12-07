<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\DiscountTypeInfo;
use Modules\Catalog\Contracts\PricedItem;
use Modules\Catalog\Contracts\PublishedProfile;
use Modules\Catalog\Contracts\TerminalLayout;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Catalog\Domain\LinePricer;
use Modules\Catalog\Infrastructure\Persistence\ProfileVersionRecord;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

final class DatabaseCatalogReader implements CatalogReader
{
    public function __construct(private readonly UserDirectory $users) {}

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
            $rows = array_values($rows->all());
            /** @var list<array<string, mixed>> $decoded */
            $decoded = array_map(fn ($row) => (array) json_decode((string) $row->snapshot, true, 512, JSON_THROW_ON_ERROR), $rows);
            [$snapshots, $withImage] = PublishedImages::overlay($decoded);
            foreach ($rows as $i => $row) {
                $profiles[] = [
                    'id' => (string) $row->ulid, 'slug' => (string) $row->slug, 'name' => (string) $row->name,
                    'version' => (int) $row->version, 'is_default' => (bool) $row->is_default,
                    'snapshot' => $snapshots[$i],
                ];
                $tag[] = [(string) $row->ulid, (int) $row->version, (bool) $row->is_default];
            }
            $tag[] = $withImage;
        }

        return new TerminalLayout($terminal, $profiles, '"'.substr(hash('sha256', json_encode($tag, JSON_THROW_ON_ERROR)), 0, 32).'"');
    }

    public function priceLine(string $profileUlid, int $version, string $productUlid, array $modifierOptionUlids, ?string $pageUlid = null): PricedItem
    {
        $snapshot = $this->snapshot($profileUlid, $version);
        $found = null;
        foreach ((array) ($snapshot['pages'] ?? []) as $page) {
            foreach ((array) $page['items'] as $candidate) {
                if ($candidate['product_id'] === $productUlid && ($found === null || $page['id'] === $pageUlid)) {
                    $found = [$page, $candidate];
                    if ($pageUlid === null || $page['id'] === $pageUlid) {
                        break 2;
                    }
                }
            }
        }
        if ($found === null) {
            throw new DomainRuleViolation('CATALOG_ITEM_NOT_IN_VERSION', 'This item is not on the published POS layout.');
        }
        [$page, $item] = $found;
        $line = LinePricer::price($item, array_values($modifierOptionUlids));

        return new PricedItem($line->productId, $line->type, $line->sku, $line->name, $line->basePriceCentavos, $line->unitPriceCentavos,
            $line->bundleDiscountPpm, $line->discountEligible, $line->modifiers, $line->components,
            (string) $page['id'], (string) $page['name'], self::receiptAttributes((array) ($snapshot['profile']['attribute_schema'] ?? []), $item['attributes'] ?? null),
            (bool) ($item['active'] ?? true));
    }

    /**
     * The custom values a profile shows on receipts, as label and text.
     *
     * @param  array<int, array<string, mixed>>  $schema
     * @return list<array{label: string, value: string}>
     */
    private static function receiptAttributes(array $schema, mixed $values): array
    {
        $out = [];
        foreach ($schema as $field) {
            $value = is_array($values) ? ($values[$field['key']] ?? null) : null;
            if (empty($field['show_on_receipt']) || $value === null || $value === '') {
                continue;
            }
            $out[] = ['label' => (string) $field['label'], 'value' => is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value];
        }

        return $out;
    }

    public function discountType(string $profileUlid, int $version, string $code): ?DiscountTypeInfo
    {
        foreach ((array) ($this->snapshot($profileUlid, $version)['discount_types'] ?? []) as $type) {
            if ($type['code'] === $code) {
                return new DiscountTypeInfo($type['id'], $type['code'], $type['name'], $type['kind'], (int) $type['rate_ppm'], (bool) $type['requires_reference'], (bool) ($type['active'] ?? true));
            }
        }

        return null;
    }

    public function publishedProfile(string $profileUlid, ?int $version = null): ?PublishedProfile
    {
        $row = DB::table('cat_profiles')->where('ulid', $profileUlid)->first(['status', 'published_version']);
        if ($row === null || ($version === null && ($row->status !== 'active' || $row->published_version === null))) {
            return null;
        }
        $version ??= (int) $row->published_version;
        try {
            $profile = (array) ($this->snapshot($profileUlid, $version)['profile'] ?? []);
        } catch (DomainRuleViolation) {
            return null;
        }

        return new PublishedProfile($profileUlid, (string) $profile['name'], $version, (string) $profile['tax_mode'], (int) $profile['vat_ppm'],
            array_values(array_map('strval', (array) $profile['payment_methods'])),
            ($profile['receipt_header'] ?? null) === null ? null : (string) $profile['receipt_header'],
            ($profile['receipt_footer'] ?? null) === null ? null : (string) $profile['receipt_footer']);
    }

    public function terminal(string $terminalUlid): ?TerminalSummary
    {
        return $this->summaries(DB::table('cat_terminals')->where('ulid', $terminalUlid))[0] ?? null;
    }

    /** Only accounts linked to an employee may operate a terminal (ADR 040 item 3); others get none. */
    public function terminalsForUser(string $userUlid): array
    {
        if ($this->users->employeeUlidFor($userUlid) === null) {
            return [];
        }

        return $this->summaries(DB::table('cat_terminals')
            ->whereIn('id', fn ($q) => $q->select('terminal_id')->from('cat_terminal_users')->where('user_ulid', $userUlid)));
    }

    public function isAssigned(string $terminalUlid, string $userUlid): bool
    {
        if ($this->users->employeeUlidFor($userUlid) === null) {
            return false;
        }

        return DB::table('cat_terminal_users as u')->join('cat_terminals as t', 't.id', '=', 'u.terminal_id')
            ->where('t.ulid', $terminalUlid)->where('u.user_ulid', $userUlid)->exists();
    }

    /** @var array<string, array<string, mixed>> Published snapshots never change, so one read per request is enough. */
    private array $snapshots = [];

    /** @return array<string, mixed> */
    private function snapshot(string $profileUlid, int $version): array
    {
        return $this->snapshots[$profileUlid.':'.$version] ??= $this->loadSnapshot($profileUlid, $version);
    }

    /** @return array<string, mixed> */
    private function loadSnapshot(string $profileUlid, int $version): array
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
