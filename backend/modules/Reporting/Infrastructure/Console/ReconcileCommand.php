<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Reporting\Application\Projections\HeadcountProjection;
use Modules\Reporting\Application\Projections\Reconciler;

/** reporting:reconcile (spec 11 §2, ADR 035 item 8): yesterday by default. Exits 1 on a mismatch. */
final class ReconcileCommand extends Command
{
    protected $signature = 'reporting:reconcile {--date= : Business date, YYYY-MM-DD (default yesterday)}';

    protected $description = "Compare a day's report projections with the source modules";

    public function handle(Reconciler $reconciler, HeadcountProjection $headcount): int
    {
        $date = (string) ($this->option('date') ?? (new \DateTimeImmutable($headcount->today()))->modify('-1 day')->format('Y-m-d'));
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $this->error('--date must be a date (YYYY-MM-DD).');

            return self::INVALID;
        }
        $mismatches = $reconciler->day($date);
        if ($mismatches === []) {
            $this->info("{$date}: the projections match the source modules.");

            return self::SUCCESS;
        }
        foreach ($mismatches as $figure => $pair) {
            $this->error("{$date} {$figure}: projection {$pair['projection']}, source {$pair['source']}");
        }

        return self::FAILURE;
    }
}
