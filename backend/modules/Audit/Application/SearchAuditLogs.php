<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\ActorDirectory;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

/** GET /audit-logs: exact-match filters, sort by occurred_at only, newest first by default (02 §2). */
final readonly class SearchAuditLogs
{
    public function __construct(private AuditLogReader $reader, private ActorDirectory $actors) {}

    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(['occurred_at'], AuditLogFilter::FIELDS, '-occurred_at');
    }

    public function page(ListQuery $query): Paginator
    {
        $filter = AuditLogFilter::fromInput($query->filters, $this->actors, 'filter.');
        $newestFirst = ($query->sort[0]['dir'] ?? 'desc') === 'desc';
        if ($filter->matchesNothing) {
            return new Paginator([], $query->pageNumber, $query->pageSize, 0);
        }

        $total = $this->reader->count($filter);
        $items = $total === 0 ? [] : $this->reader->page($filter, $newestFirst, $query->pageNumber, $query->pageSize);

        return new Paginator(AuditLogEntry::nameAll($items, $this->actors), $query->pageNumber, $query->pageSize, $total);
    }

    public function find(string $ulid): ?AuditLogEntry
    {
        $entry = $this->reader->find($ulid);

        return $entry === null ? null : AuditLogEntry::nameAll([$entry], $this->actors)[0];
    }
}
