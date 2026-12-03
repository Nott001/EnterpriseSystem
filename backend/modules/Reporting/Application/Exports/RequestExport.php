<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Reporting\Application\Reports\SalesScope;
use Modules\Reporting\Infrastructure\Jobs\RunExportJob;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * POST /reports/exports (spec 11 §4, ADR 035 items 12–15). Checks the permission, the columns and the row count,
 * captures the requester's scope, audits, then queues the CSV (or, for "pdf", records the print export).
 */
final readonly class RequestExport
{
    public const SUBJECT = 'report_export';

    public function __construct(
        private ExportRegistry $registry,
        private Exports $exports,
        private CurrentUser $user,
        private SalesScope $salesScope,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $columns  Empty for the report's default columns.
     * @return string The export's ULID.
     */
    public function __invoke(string $report, array $params, string $format, string $reason, array $columns): string
    {
        $identity = $this->user->identity() ?? throw new Unauthenticated;
        $definition = $this->registry->get($report) ?? throw new DomainRuleViolation('EXPORT_UNKNOWN_REPORT', 'There is no export of this report.');
        $scope = new ExportScope($identity->ulid, $identity->displayName, $this->salesScope->terminals(), array_values($identity->permissions));
        if (! $scope->holdsAny($definition->permissions())) {
            throw new Forbidden;
        }
        $params = $definition->normalize($params);
        $columns = $this->columns($definition, $columns, $scope);
        $rows = $definition->count($params, $scope);
        $max = (int) config($format === 'pdf' ? 'reporting.print_max_rows' : 'reporting.export_max_rows');
        if ($rows > $max) {
            throw new DomainRuleViolation('EXPORT_TOO_LARGE', sprintf('This export has %s rows; the limit is %s%s. Narrow the filters.',
                number_format($rows), number_format($max), $format === 'pdf' ? ' for a printed export' : ''), ['rows' => $rows, 'limit' => $max]);
        }

        $ulid = strtoupper((string) Str::ulid());
        DB::transaction(function () use ($ulid, $report, $params, $format, $reason, $columns, $scope, $rows): void {
            $now = $this->exports->now();
            DB::table('rpt_exports')->insert([
                'ulid' => $ulid, 'user_ulid' => $scope->userUlid, 'report' => $report, 'format' => $format, 'reason' => $reason,
                'params' => json_encode($params + ['_columns' => $columns, '_scope' => $scope->toArray()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                // A print export has no file: it is ready at once and opens the print view (ADR 035 item 14).
                'status' => $format === 'pdf' ? 'ready' : 'queued', 'row_count' => $format === 'pdf' ? $rows : null,
                'expires_at' => $format === 'pdf' ? $this->exports->later((int) config('reporting.export_ttl_hours')) : null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit->record('report.exported', new AuditSubject(self::SUBJECT, $ulid), [],
                ['report' => $report, 'format' => $format, 'params' => $params, 'columns' => $columns, 'row_count' => $rows], $reason);
            if ($format === 'csv') {
                RunExportJob::dispatch($ulid)->afterCommit();
            }
        });

        return $ulid;
    }

    /**
     * @param  list<string>  $requested
     * @return list<string>
     */
    private function columns(ExportDefinition $definition, array $requested, ExportScope $scope): array
    {
        if ($requested === []) {
            return $definition->defaultColumns();
        }
        $unknown = array_values(array_diff($requested, $definition->columns()));
        if ($unknown !== []) {
            throw new DomainRuleViolation('EXPORT_UNKNOWN_COLUMNS', 'Some columns are not in this report.', ['columns' => $unknown]);
        }
        $refused = array_values(array_filter($requested, fn (string $c) => $definition->revealPermissions($c) !== [] && ! $scope->holdsAny($definition->revealPermissions($c))));
        if ($refused !== []) {
            throw new Forbidden('FORBIDDEN', "You don't have permission to export these columns.", ['columns' => $refused]);
        }

        // File order follows the report, whatever order they were ticked in.
        return array_values(array_intersect($definition->columns(), $requested));
    }
}
