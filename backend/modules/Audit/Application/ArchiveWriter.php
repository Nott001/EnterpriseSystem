<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Modules\Audit\Domain\AuditChain;
use Modules\Shared\Domain\Clock;

/**
 * Writes aged audit rows as gzip NDJSON with a SHA-256 manifest after verifying their chain links.
 * It does not delete rows; the handler does that through the retention connection (ADR 037 item 18).
 */
final readonly class ArchiveWriter
{
    private const BATCH = 1000;

    public function __construct(
        private AuditLogStore $store,
        private ConnectionResolverInterface $db,
        private FilesystemFactory $files,
        private Clock $clock,
    ) {}

    public function write(DateTimeImmutable $cutoff, int $ruleVersion): ?ArchiveManifest
    {
        $bounds = $this->bounds($cutoff);
        if ($bounds === null) {
            return null;
        }
        [$firstId, $lastId] = $bounds;

        $verification = (new VerifyAuditChainIds($this->store))($firstId, $lastId);
        if (! $verification->ok) {
            throw new \RuntimeException('AUDIT_ARCHIVE_CHAIN_BROKEN: '.($verification->reason ?? 'UNKNOWN'));
        }

        $now = $this->clock->now();
        $base = sprintf('audit/retention/%s/%s', $now->format('Y/m/d'), strtoupper(bin2hex(random_bytes(13))));
        $file = $base.'.ndjson.gz';
        $manifestFile = $base.'.manifest.json';

        [$sha256, $count, $lastHash] = $this->writeFile($file, $firstId, $lastId);

        $manifest = new ArchiveManifest(
            $file,
            $manifestFile,
            $firstId,
            $lastId,
            $lastHash,
            $count,
            $sha256,
            $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
            $ruleVersion,
        );

        $this->files->disk('backups')->put(
            $manifestFile,
            json_encode($manifest->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        return $manifest;
    }

    /** @return array{0: int, 1: int}|null */
    private function bounds(DateTimeImmutable $cutoff): ?array
    {
        $connection = $this->connection();
        $firstNewer = $connection->table('aud_logs')
            ->where('occurred_at', '>=', $cutoff->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'))
            ->orderBy('id')
            ->value('id');

        $query = $connection->table('aud_logs');
        if ($firstNewer !== null) {
            $query->where('id', '<', (int) $firstNewer);
        }

        $firstId = (clone $query)->min('id');
        $lastId = (clone $query)->max('id');
        if ($firstId === null || $lastId === null) {
            return null;
        }

        return [(int) $firstId, (int) $lastId];
    }

    /** @return array{0: string, 1: int, 2: string} sha256, row count, last hash */
    private function writeFile(string $path, int $firstId, int $lastId): array
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Could not open the audit archive buffer.');
        }

        $hash = hash_init('sha256');
        $gzip = deflate_init(ZLIB_ENCODING_GZIP);
        if ($gzip === false) {
            throw new \RuntimeException('Could not start the audit archive compressor.');
        }

        $count = 0;
        $lastHash = AuditChain::GENESIS_HASH;
        $afterId = $firstId - 1;

        while (true) {
            $rows = $this->store->rowsBetween($afterId, $lastId, self::BATCH);
            if ($rows === []) {
                break;
            }

            $chunk = '';
            foreach ($rows as $row) {
                $record = $row;
                /** @var DateTimeImmutable $occurredAt */
                $occurredAt = $record['occurred_at'];
                $record['occurred_at'] = $occurredAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
                $chunk .= json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
                $afterId = (int) $record['id'];
                $lastHash = (string) $record['hash'];
                $count++;
            }

            $encoded = deflate_add($gzip, $chunk, ZLIB_NO_FLUSH);
            if ($encoded === false) {
                throw new \RuntimeException('Could not compress the audit archive.');
            }
            fwrite($stream, $encoded);
            hash_update($hash, $encoded);
        }

        $tail = deflate_add($gzip, '', ZLIB_FINISH);
        if ($tail === false) {
            throw new \RuntimeException('Could not finish the audit archive.');
        }
        fwrite($stream, $tail);
        hash_update($hash, $tail);

        rewind($stream);
        $this->files->disk('backups')->writeStream($path, $stream);
        fclose($stream);

        return [hash_final($hash), $count, $lastHash];
    }

    private function connection(): ConnectionInterface
    {
        return $this->db->connection();
    }
}
