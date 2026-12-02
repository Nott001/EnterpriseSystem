<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Response shapes for the Payroll API. Internal ids never leave; ETags are "ulid:version" hashes (02 §5). */
final class PayrollPresenter
{
    use HandlesETags;

    public function __construct(private readonly UserDirectory $users) {}

    public function etagOf(string $ulid, int $version): string
    {
        return $this->etag($ulid, $version);
    }

    /**
     * @param  list<RuleSetRecord>  $records
     * @return list<array<string, mixed>>
     */
    public function ruleSets(array $records, bool $withDefinition = false): array
    {
        $ids = array_map(fn (RuleSetRecord $r) => $r->id, $records);
        $used = $ids === [] ? [] : array_flip(array_map(intval(...), DB::table('pay_runs')->whereIn('rule_set_id', $ids)->distinct()->pluck('rule_set_id')->all()));
        $names = $this->names(array_merge(...array_map(fn (RuleSetRecord $r) => array_filter([$r->created_by, $r->activated_by]), $records)));

        return array_map(fn (RuleSetRecord $r) => $this->ruleSet($r, isset($used[$r->id]), $names, $withDefinition), $records);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function ruleSet(RuleSetRecord $r, bool $inUse, array $names = [], bool $withDefinition = true): array
    {
        if ($names === []) {
            $names = $this->names(array_values(array_filter([$r->created_by, $r->activated_by])));
        }

        return [
            'id' => $r->ulid, 'code' => $r->code, 'version' => (int) $r->version, 'name' => $r->name, 'status' => $r->status,
            'periods_per_year' => (int) ($r->definition['periods_per_year'] ?? 0),
            'effective_from' => $r->effective_from === null ? null : substr($r->effective_from, 0, 10),
            'editable' => $r->status === 'draft', 'in_use' => $inUse,
            'created_by' => self::person($r->created_by, $names), 'created_at' => self::iso($r->created_at),
            'activated_by' => $r->activated_by === null ? null : self::person($r->activated_by, $names),
            'activated_at' => $r->activated_at === null ? null : self::iso($r->activated_at),
        ] + ($withDefinition ? ['definition' => $r->definition] : []) + ['etag' => $this->etag($r->ulid, (int) $r->row_version)];
    }

    /**
     * Periods with their run, if any (one regular run per period).
     *
     * @param  list<PeriodRecord>  $periods
     * @return list<array<string, mixed>>
     */
    public function periods(array $periods): array
    {
        $ids = array_map(fn (PeriodRecord $p) => $p->id, $periods);
        $runs = $ids === [] ? collect() : DB::table('pay_runs')->whereIn('period_id', $ids)->get(['period_id', 'ulid', 'status'])->keyBy('period_id');

        return array_map(function (PeriodRecord $p) use ($runs): array {
            $run = $runs->get($p->id);

            return $this->period($p) + ['run' => $run === null ? null : ['id' => $run->ulid, 'status' => $run->status]];
        }, $periods);
    }

    /** @return array<string, mixed> */
    public function period(PeriodRecord $p): array
    {
        return [
            'id' => $p->ulid, 'payroll_group' => $p->payroll_group, 'code' => $p->code, 'start_date' => $p->start_date,
            'end_date' => $p->end_date, 'pay_date' => $p->pay_date, 'cutoff_index' => (int) $p->cutoff_index,
        ];
    }

    /**
     * @param  list<string>  $ulids
     * @return array<string, string>
     */
    public function names(array $ulids): array
    {
        $ulids = array_values(array_unique($ulids));

        return $ulids === [] ? [] : $this->users->displayNames($ulids);
    }

    /**
     * @param  array<string, string>  $names
     * @return array{id: string, display_name: string}
     */
    public static function person(string $ulid, array $names): array
    {
        return ['id' => $ulid, 'display_name' => $names[$ulid] ?? ($ulid === '00000000000000000000000000' ? 'System' : 'Unknown user')];
    }

    public static function iso(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
