<?php

declare(strict_types=1);

namespace Modules\Audit\Privacy;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Modules\Audit\Application\ArchiveManifest;
use Modules\Audit\Application\ArchiveWriter;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionHandler;
use Modules\Shared\Application\Privacy\RetentionRules;

/** audit.logs: archive aged rows to the backups bucket, then delete them through app_retention (ADR 037 item 18). */
final readonly class AuditArchiveHandler implements RetentionHandler
{
    private const BATCH = 500;

    public function __construct(
        private ArchiveWriter $writer,
        private ConnectionResolverInterface $db,
        private AuditLogger $audit,
        private RetentionRules $rules,
    ) {}

    public function category(): string
    {
        return 'audit.logs';
    }

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
    {
        return $this->eligible($this->cutoff($retainDays, $now))->count();
    }

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
    {
        $rule = $this->rules->active($this->category());
        $version = $rule === null ? 1 : $rule->version;
        $manifest = $this->writer->write($this->cutoff($retainDays, $now), $version);
        if ($manifest === null) {
            return new DisposalResult(0, 'archive');
        }

        $this->deleteThroughRetention($manifest);
        $this->audit->record('audit.retention_archived', after: $manifest->toArray());

        return new DisposalResult($manifest->rowCount, 'archive');
    }

    private function cutoff(int $retainDays, DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify("-{$retainDays} days");
    }

    private function eligible(DateTimeImmutable $cutoff): Builder
    {
        $connection = $this->db->connection();
        $firstNewer = $connection->table('aud_logs')
            ->where('occurred_at', '>=', $cutoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'))
            ->orderBy('id')
            ->value('id');

        $query = $connection->table('aud_logs');
        if ($firstNewer !== null) {
            $query->where('id', '<', (int) $firstNewer);
        }

        return $query;
    }

    private function deleteThroughRetention(ArchiveManifest $manifest): void
    {
        $retention = $this->retentionConnection();

        do {
            $deleted = $retention->table('aud_logs')
                ->where('id', '>=', $manifest->firstId)
                ->where('id', '<=', $manifest->lastId)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->delete();
        } while ($deleted === self::BATCH);
    }

    private function retentionConnection(): ConnectionInterface
    {
        return $this->db->connection('retention');
    }
}
