<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\ActorDirectory;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * POST /audit-logs/export (ADR 026 item 10): the list's filters as CSV. More than 10,000 matching rows is refused,
 * never cut short. No changes or hashes leave this way. Every cell is guarded against CSV injection (VAL-06).
 */
final readonly class ExportAuditLogs
{
    public const MAX_ROWS = 10000;

    public const COLUMNS = ['occurred_at', 'id', 'actor_id', 'actor_name', 'actor_roles', 'action', 'subject_type', 'subject_id', 'outcome', 'ip', 'trace_id', 'reason'];

    private const CHUNK = 1000;

    public function __construct(
        private AuditLogReader $reader,
        private ActorDirectory $actors,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /**
     * Counts, audits audit.exported and returns the file name and a writer that emits the CSV to a stream.
     *
     * @return array{filename: string, write: callable(resource): void}
     *
     * @throws DomainRuleViolation EXPORT_TOO_LARGE
     */
    public function __invoke(AuditLogFilter $filter): array
    {
        $rows = $filter->matchesNothing ? 0 : $this->reader->count($filter);
        if ($rows > self::MAX_ROWS) {
            throw new DomainRuleViolation('EXPORT_TOO_LARGE', sprintf(
                'This export has %s rows; the limit is %s. Narrow the date range.',
                number_format($rows),
                number_format(self::MAX_ROWS),
            ));
        }

        $this->audit->record('audit.exported', after: ['filters' => $filter->input, 'rows' => $rows]);

        $stamp = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');

        return [
            'filename' => "audit-log-{$stamp}.csv",
            'write' => function ($out) use ($filter, $rows): void {
                fputcsv($out, self::COLUMNS, eol: "\r\n", escape: '');
                if ($rows === 0) {
                    return;
                }
                $this->reader->chunk($filter, self::CHUNK, function (array $entries) use ($out): void {
                    foreach (AuditLogEntry::nameAll($entries, $this->actors) as $entry) {
                        fputcsv($out, array_map(self::guard(...), self::cells($entry)), eol: "\r\n", escape: '');
                    }
                });
            },
        ];
    }

    /** @return list<string> */
    private static function cells(AuditLogEntry $e): array
    {
        return [
            $e->occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            $e->ulid,
            $e->actorUlid ?? '',
            $e->actorName ?? '',
            implode(',', $e->actorRoles),
            $e->action,
            $e->subjectType ?? '',
            $e->subjectUlid ?? '',
            $e->outcome,
            $e->ip ?? '',
            $e->traceId ?? '',
            $e->reason ?? '',
        ];
    }

    /** VAL-06: a cell a spreadsheet would read as a formula gets a leading apostrophe. */
    public static function guard(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }
}
