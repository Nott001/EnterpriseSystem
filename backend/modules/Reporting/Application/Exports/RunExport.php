<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Reporting\Contracts\Events\ExportReady;
use Modules\Shared\Application\Csv\CsvCell;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Writes a queued CSV export to the private exports disk as {user}/{ulid}.csv (spec 11 §4, ADR 035 items 12 and 13),
 * with the VAL-06 guard on every cell. An export that outgrows the limit while running fails rather than being cut.
 */
final readonly class RunExport
{
    public const DISK = 'exports';

    public function __construct(
        private ExportRegistry $registry,
        private Exports $exports,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    public function __invoke(string $ulid): void
    {
        $claimed = DB::table('rpt_exports')->where('ulid', $ulid)->where('status', 'queued')->update(['status' => 'running', 'updated_at' => $this->exports->now()]);
        if ($claimed === 0) {
            return; // already run, or not a CSV export
        }
        $row = DB::table('rpt_exports')->where('ulid', $ulid)->first() ?? throw new \LogicException("Export {$ulid} vanished.");
        try {
            ['params' => $params, 'scope' => $scope, 'columns' => $columns] = Exports::stored($row);
            $definition = $this->registry->get((string) $row->report) ?? throw new \RuntimeException("Unknown export report {$row->report}.");
            $max = (int) config('reporting.export_max_rows');
            $out = fopen('php://temp', 'w+b') ?: throw new \RuntimeException('No temporary stream.');
            fputcsv($out, $columns, eol: "\r\n", escape: '');
            $count = 0;
            $definition->each($params, $scope, $columns, function (array $r) use ($out, $columns, &$count, $max): void {
                if (++$count > $max) {
                    throw new \OverflowException('The export grew past the row limit while it ran.');
                }
                fputcsv($out, array_map(fn (string $c) => CsvCell::guard(self::cell($r[$c] ?? null)), $columns), eol: "\r\n", escape: '');
            });
            rewind($out);
            $key = "{$scope->userUlid}/{$ulid}.csv";
            Storage::disk(self::DISK)->put($key, $out);
            fclose($out);
            DB::table('rpt_exports')->where('ulid', $ulid)->update([
                'status' => 'ready', 'row_count' => $count, 'file_key' => $key,
                'expires_at' => $this->exports->later((int) config('reporting.export_ttl_hours')), 'updated_at' => $this->exports->now(),
            ]);
            $this->events->publish(new ExportReady($this->ulids->generate(), $this->clock->now(), $ulid, $scope->userUlid, (string) $row->report, $count));
        } catch (\Throwable $e) {
            Log::error('reporting.export_failed', ['export' => $ulid, 'report' => $row->report, 'exception' => $e::class, 'message' => $e->getMessage()]);
            DB::table('rpt_exports')->where('ulid', $ulid)->update([
                'status' => 'failed', 'updated_at' => $this->exports->now(),
                'error' => $e instanceof \OverflowException ? 'The export grew past the row limit. Narrow the filters and try again.' : 'The export could not be completed. Try again.',
            ]);
        }
    }

    /** One CSV cell, before the VAL-06 guard: lists are joined and booleans spelled out. */
    public static function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : (string) json_encode($v), $value)),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }
}
