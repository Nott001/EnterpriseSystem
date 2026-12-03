<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\Periods;

use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Domain\Periods\PeriodGenerator;
use Modules\Payroll\Infrastructure\Persistence\PeriodRecord;
use Modules\Payroll\ModuleServiceProvider;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/** Pay periods (spec 10 §3): generated per year and payroll group, idempotently; existing periods never change. */
final readonly class Periods
{
    public const GROUPS = ['SEMI_MONTHLY', 'MONTHLY'];

    public function __construct(
        private TransactionManager $transactions,
        private PayrollAudit $audit,
        private UlidGenerator $ulids,
        private SettingsReader $settings,
    ) {}

    /** @return array{created: int, periods: list<PeriodRecord>} */
    public function generate(int $year, string $payrollGroup): array
    {
        return $this->transactions->run(function () use ($year, $payrollGroup): array {
            $move = $this->settings->get('payroll', 'weekend_pay_date') !== ModuleServiceProvider::WEEKEND_KEEP;
            $rows = [];
            foreach (PeriodGenerator::forYear($year, $payrollGroup, $move) as $period) {
                $rows[] = ['ulid' => $this->ulids->generate()->value, 'payroll_group' => $payrollGroup] + $period;
            }
            $created = PeriodRecord::query()->insertOrIgnore($rows);
            if ($created > 0) {
                $this->audit->event('pay_period.generated', 'pay_period', $rows[0]['ulid'], [], [
                    'year' => $year, 'payroll_group' => $payrollGroup, 'created' => $created,
                ]);
            }

            return ['created' => $created, 'periods' => $this->list($payrollGroup, $year)];
        });
    }

    /** @return list<PeriodRecord> */
    public function list(?string $payrollGroup, ?int $year): array
    {
        $query = PeriodRecord::query()->orderBy('start_date')->orderBy('payroll_group');
        if ($payrollGroup !== null) {
            $query->where('payroll_group', $payrollGroup);
        }
        if ($year !== null) {
            $query->whereBetween('start_date', [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)]);
        }

        return array_values($query->get()->all());
    }

    public function find(string $ulid): PeriodRecord
    {
        return PeriodRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }
}
