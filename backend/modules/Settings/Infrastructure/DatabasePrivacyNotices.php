<?php

declare(strict_types=1);

namespace Modules\Settings\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Settings\Application\PrivacyNoticeStore;
use Modules\Settings\Contracts\PrivacyNotice;
use Modules\Settings\Contracts\PrivacyNotices;

/** sys_privacy_notices: the PrivacyNotices contract for other modules, and the store the publish use case writes. */
final readonly class DatabasePrivacyNotices implements PrivacyNotices, PrivacyNoticeStore
{
    private const TS = 'Y-m-d H:i:s.u';

    public function __construct(private ConnectionResolverInterface $db) {}

    public function current(): ?PrivacyNotice
    {
        return $this->map($this->table()->orderByDesc('version')->first());
    }

    public function latestVersion(): int
    {
        return (int) $this->table()->max('version');
    }

    public function insert(int $version, string $bodyMd, \DateTimeImmutable $publishedAt, string $publishedBy): bool
    {
        try {
            return $this->table()->insert([
                'version' => $version,
                'body_md' => $bodyMd,
                'published_at' => $publishedAt->setTimezone(new \DateTimeZone('UTC'))->format(self::TS),
                'published_by' => $publishedBy,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public function find(int $version): ?PrivacyNotice
    {
        return $this->map($this->table()->where('version', $version)->first());
    }

    private function table(): Builder
    {
        return $this->db->connection()->table('sys_privacy_notices');
    }

    private function map(?object $row): ?PrivacyNotice
    {
        if ($row === null) {
            return null;
        }
        /** @var object{version: int|string, body_md: string, published_at: string} $row */

        return new PrivacyNotice(
            (int) $row->version,
            (string) $row->body_md,
            new \DateTimeImmutable((string) $row->published_at, new \DateTimeZone('UTC')),
        );
    }
}
