<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Domain\AuditChain;
use Modules\Shared\Domain\Clock;

/**
 * The daily export (LOG-02): one finished UTC day as gzip JSON lines, plus a manifest. Each line is the canonical
 * row with its hashes, so the chain can be checked from the file alone. The same rows always give the same bytes.
 *
 * Rows are the contiguous id range of that day, so no link of the chain is missing from the file.
 */
final readonly class ArchiveAuditDay
{
    private const CHUNK = 1000;

    public function __construct(
        private AuditLogStore $logs,
        private AuditArchiveStore $archive,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $date  Y-m-d in UTC; yesterday when null.
     * @return int Rows written.
     *
     * @throws \InvalidArgumentException When the date is malformed or the day is not over.
     */
    public function __invoke(?string $date = null): int
    {
        $utc = new \DateTimeZone('UTC');
        $today = $this->clock->now()->setTimezone($utc)->setTime(0, 0);
        $date ??= $today->modify('-1 day')->format('Y-m-d');
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $utc);
        if ($from === false || $from->format('Y-m-d') !== $date || $from >= $today) {
            throw new \InvalidArgumentException('Pass a finished UTC day as YYYY-MM-DD.');
        }

        $file = tmpfile();
        if ($file === false) {
            throw new \RuntimeException('Cannot create a temporary file.');
        }
        $summary = $this->logs->inSnapshot(fn (): array => $this->write($file, $from));

        $sha256 = hash_init('sha256');
        rewind($file);
        hash_update_stream($sha256, $file);
        rewind($file);

        $key = 'audit/'.$from->format('Y/m/d');
        $this->archive->put($key.'.jsonl.gz', $file);
        $this->archive->put($key.'.manifest.json', json_encode(
            ['date' => $date, ...$summary, 'sha256' => hash_final($sha256)],
            JSON_THROW_ON_ERROR,
        ));
        $this->audit->record('audit.archived', after: ['date' => $date, 'rows' => $summary['rows']]);

        return $summary['rows'];
    }

    /**
     * @param  resource  $file
     * @return array{rows: int, first_prev_hash: string|null, last_hash: string|null}
     */
    private function write($file, \DateTimeImmutable $from): array
    {
        $gzip = deflate_init(ZLIB_ENCODING_GZIP) ?: throw new \RuntimeException('Cannot start gzip.');
        $summary = ['rows' => 0, 'first_prev_hash' => null, 'last_hash' => null];

        $range = $this->logs->idRange($from, $from->modify('+1 day'));
        if ($range !== null) {
            $after = $range[0] - 1;
            do {
                $rows = $this->logs->rowsBetween($after, $range[1], self::CHUNK);
                foreach ($rows as $row) {
                    self::emit($file, deflate_add($gzip, AuditChain::canonicalJson($row)."\n", ZLIB_NO_FLUSH));
                    $summary['rows']++;
                    $summary['first_prev_hash'] ??= (string) $row['prev_hash'];
                    $summary['last_hash'] = (string) $row['hash'];
                    $after = (int) $row['id'];
                }
            } while (count($rows) === self::CHUNK);
        }
        self::emit($file, deflate_add($gzip, '', ZLIB_FINISH));

        return $summary;
    }

    /** @param  resource  $file */
    private static function emit($file, string|false $bytes): void
    {
        if ($bytes === false || fwrite($file, $bytes) !== strlen($bytes)) {
            throw new \RuntimeException('Cannot write the export file.');
        }
    }
}
