<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Payroll\Application\Runs\EntryLines;
use Modules\Payroll\Application\Runs\RunWorkflow;
use Modules\Payroll\Infrastructure\Persistence\EntryLineRecord;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\PayslipRecord;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Response shapes for the Payroll API. Internal ids never leave; ETags are "ulid:version" hashes (02 §5). */
final class PayrollPresenter
{
    use HandlesETags;

    public function __construct(private readonly UserDirectory $users, private readonly SettingsReader $settings, private readonly RunWorkflow $workflow) {}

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
     * @param  list<RunRecord>  $runs
     * @return list<array<string, mixed>>
     */
    public function runs(array $runs): array
    {
        $periods = PeriodRecord::query()->whereIn('id', array_map(fn (RunRecord $r) => $r->period_id, $runs) ?: [0])->get()->keyBy('id');
        $ruleSets = RuleSetRecord::query()->whereIn('id', array_map(fn (RunRecord $r) => $r->rule_set_id, $runs) ?: [0])->get()->keyBy('id');
        $people = [];
        foreach ($runs as $r) {
            array_push($people, ...array_filter([$r->created_by, $r->submitted_by, $r->approved_by, $r->released_by]));
        }
        $names = $this->names($people);

        return array_map(function (RunRecord $r) use ($periods, $ruleSets, $names): array {
            /** @var PeriodRecord $period */
            $period = $periods->get($r->period_id);
            /** @var RuleSetRecord $ruleSet */
            $ruleSet = $ruleSets->get($r->rule_set_id);

            return $this->run($r, $period, $ruleSet, $names, withDecision: false);
        }, $runs);
    }

    /**
     * One run. Single-run responses also say whether the viewer may approve, reject or release it (`may_decide`);
     * the list leaves it out rather than read every run's entries.
     *
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function run(RunRecord $r, ?PeriodRecord $period = null, ?RuleSetRecord $ruleSet = null, array $names = [], bool $withDecision = true): array
    {
        $period ??= PeriodRecord::query()->findOrFail($r->period_id);
        $ruleSet ??= RuleSetRecord::query()->findOrFail($r->rule_set_id);
        if ($names === []) {
            $names = $this->names(array_values(array_filter([$r->created_by, $r->submitted_by, $r->approved_by, $r->released_by])));
        }
        $who = fn (?string $ulid) => $ulid === null ? null : self::person($ulid, $names);
        $when = fn (?string $ts) => $ts === null ? null : self::iso($ts);

        return [
            'id' => $r->ulid, 'period' => $this->period($period), 'payroll_group' => $r->payroll_group,
            'rule_set' => ['id' => $ruleSet->ulid, 'code' => $ruleSet->code, 'version' => (int) $ruleSet->version, 'name' => $ruleSet->name],
            'rule_set_override_reason' => $r->rule_set_override_reason, 'status' => $r->status, 'headcount' => (int) $r->headcount,
            'totals' => [
                'gross_centavos' => (int) $r->gross_centavos, 'deductions_centavos' => (int) $r->deductions_centavos, 'net_centavos' => (int) $r->net_centavos,
            ],
            'created_by' => $who($r->created_by), 'created_at' => self::iso($r->created_at),
            'submitted_by' => $who($r->submitted_by), 'submitted_at' => $when($r->submitted_at),
            'approved_by' => $who($r->approved_by), 'approved_at' => $when($r->approved_at),
            'rejected_reason' => $r->rejected_reason,
            'released_by' => $who($r->released_by), 'released_at' => $when($r->released_at),
            'etag' => $this->etag($r->ulid, (int) $r->version),
        ] + ($withDecision ? ['may_decide' => $this->workflow->mayDecide($r)] : []);
    }

    /**
     * Entries with the ULID of their payslip once released (for batch printing).
     *
     * @param  list<EntryRecord>  $entries
     * @return list<array<string, mixed>>
     */
    public function entries(array $entries): array
    {
        $ids = array_map(fn (EntryRecord $e) => $e->id, $entries);
        $payslips = $ids === [] ? [] : PayslipRecord::query()->whereIn('entry_id', $ids)->pluck('ulid', 'entry_id')->all();

        return array_map(fn (EntryRecord $e) => $this->entry($e, $payslips[$e->id] ?? null), $entries);
    }

    /** @return array<string, mixed> */
    public function entry(EntryRecord $e, ?string $payslipUlid = null): array
    {
        return [
            'id' => $e->ulid,
            'employee' => [
                'id' => $e->employee_ulid, 'employee_no' => $e->employee_no, 'name' => $e->employee_name,
                'department' => $e->department_name, 'position' => $e->position_title,
            ],
            'inputs' => [
                'basic_rate_centavos' => (int) $e->basic_rate_centavos, 'basic_hours_x100' => (int) $e->basic_hours_x100,
                'honorarium_rate_centavos' => (int) $e->honorarium_rate_centavos, 'honorarium_hours_x100' => (int) $e->honorarium_hours_x100,
                'other_rate_centavos' => (int) $e->other_rate_centavos, 'other_hours_x100' => (int) $e->other_hours_x100,
            ],
            'results' => [
                'gross_centavos' => (int) $e->gross_centavos, 'sss_centavos' => (int) $e->sss_centavos,
                'philhealth_centavos' => (int) $e->philhealth_centavos, 'pagibig_centavos' => (int) $e->pagibig_centavos,
                'taxable_centavos' => (int) $e->taxable_centavos, 'tax_centavos' => (int) $e->tax_centavos,
                'loans_centavos' => (int) $e->loans_centavos, 'other_deductions_centavos' => (int) $e->other_deductions_centavos,
                'total_deductions_centavos' => (int) $e->total_deductions_centavos, 'net_centavos' => (int) $e->net_centavos,
            ],
            'status' => $e->status, 'warnings' => $e->warnings ?? [], 'edited' => $e->edited_by !== [], 'payslip_id' => $payslipUlid,
            'etag' => $this->etag($e->ulid, (int) $e->version),
        ];
    }

    /**
     * One entry with its lines and the other-deduction labels from settings, for the entry drawer.
     *
     * @return array<string, mixed>
     */
    public function entryDetail(EntryRecord $e): array
    {
        $lines = EntryLines::of($e);
        $loans = EntryLines::loanUlids($lines);

        $payslip = PayslipRecord::query()->where('entry_id', $e->id)->value('ulid');
        $labels = [];
        foreach ([1, 2, 3, 4] as $n) {
            $labels['OTHER_'.$n] = (string) $this->settings->get('payroll', 'other_deduction_label_'.$n);
        }

        return $this->entry($e, is_string($payslip) ? $payslip : null) + ['other_deduction_labels' => $labels, 'lines' => array_map(fn (EntryLineRecord $l) => [
            'kind' => $l->kind, 'code' => $l->code, 'label' => $l->label, 'quantity_x100' => $l->quantity_x100,
            'rate_centavos' => $l->rate_centavos, 'amount_centavos' => (int) $l->amount_centavos,
            'loan_id' => $l->loan_id === null ? null : ($loans[$l->loan_id] ?? null),
            'reference_entry_id' => $l->reference_entry_ulid, 'note' => $l->note,
            'entered' => ! in_array($l->kind, ['earning', 'contribution', 'tax'], true),
        ], $lines)];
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
