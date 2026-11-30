<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Modules\Privacy\Contracts\NoticeAcknowledgments;
use Modules\Shared\Domain\Clock;

/** prv_acknowledgments (01b §6.8, DATA-02). Rows are never updated: app_rw has SELECT and INSERT only. */
final readonly class DatabaseNoticeAcknowledgments implements NoticeAcknowledgments
{
    public function __construct(private ConnectionResolverInterface $db, private Clock $clock) {}

    public function hasAcknowledged(string $userUlid, int $version): bool
    {
        return $this->db->connection()->table('prv_acknowledgments')
            ->where('user_ulid', $userUlid)
            ->where('notice_version', $version)
            ->exists();
    }

    public function record(string $userUlid, int $version, ?string $ip): void
    {
        // The primary key (user_ulid, notice_version) keeps the first record; a repeat is ignored.
        $this->db->connection()->table('prv_acknowledgments')->insertOrIgnore([
            'user_ulid' => $userUlid,
            'notice_version' => $version,
            'acknowledged_at' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
            'ip' => $ip,
        ]);
    }
}
