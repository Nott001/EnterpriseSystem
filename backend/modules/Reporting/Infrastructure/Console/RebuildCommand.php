<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Reporting\Application\Projections\HeadcountProjection;
use Modules\Reporting\Application\Projections\Rebuilder;

/** reporting:rebuild (spec 11 §2, ADR 035 item 6). Dates are business (Manila) dates; the default is the last 90 days. */
final class RebuildCommand extends Command
{
    private const MAX_DAYS = 3660;

    protected $signature = 'reporting:rebuild {projection : sales, payroll, headcount or all} {--from= : First date, YYYY-MM-DD} {--to= : Last date, YYYY-MM-DD}';

    protected $description = 'Rebuild report projections from the source modules';

    public function handle(Rebuilder $rebuilder, HeadcountProjection $headcount): int
    {
        $projection = (string) $this->argument('projection');
        if (! in_array($projection, ['sales', 'payroll', 'headcount', 'all'], true)) {
            $this->error('The projection must be sales, payroll, headcount or all.');

            return self::INVALID;
        }
        $today = $headcount->today();
        $to = (string) ($this->option('to') ?? $today);
        $from = (string) ($this->option('from') ?? (new \DateTimeImmutable($to))->modify('-89 days')->format('Y-m-d'));
        if (! self::isDate($from) || ! self::isDate($to) || $from > $to
            || (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days > self::MAX_DAYS) {
            $this->error('--from and --to must be dates (YYYY-MM-DD), from on or before to, at most ten years apart.');

            return self::INVALID;
        }

        if (in_array($projection, ['sales', 'all'], true)) {
            $facts = 0;
            for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
                $facts += $rebuilder->salesDay($day->format('Y-m-d'));
            }
            $this->info("Sales: {$facts} sales and refunds replayed from {$from} to {$to}.");
        }
        if (in_array($projection, ['payroll', 'all'], true)) {
            $this->info('Payroll: '.$rebuilder->payroll($from, $to)." entries projected from {$from} to {$to}.");
        }
        if (in_array($projection, ['headcount', 'all'], true)) {
            $rebuilder->headcount($from, $to);
            $this->info("Headcount: recomputed from {$from} to {$to}.");
        }

        return self::SUCCESS;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
