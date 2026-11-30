<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Modules\Audit\Contracts\ChainStatus;
use Modules\Audit\Contracts\VerificationSummary;

/**
 * The newest audit.verified row, from the viewer (after.checked) or from audit:verify (after.rows_checked).
 * Uses the (action, occurred_at) index.
 */
final readonly class DatabaseChainStatus implements ChainStatus
{
    public function __construct(private ConnectionResolverInterface $db) {}

    public function lastVerification(): ?VerificationSummary
    {
        $row = $this->db->connection()->table('aud_logs')
            ->where('action', 'audit.verified')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first(['occurred_at', 'outcome', 'changes']);
        if ($row === null) {
            return null;
        }

        $changes = $row->changes === null ? [] : json_decode((string) $row->changes, true);
        $after = is_array($changes) && is_array($changes['after'] ?? null) ? $changes['after'] : [];
        $checked = $after['checked'] ?? $after['rows_checked'] ?? 0;

        return new VerificationSummary(
            new \DateTimeImmutable((string) $row->occurred_at, new \DateTimeZone('UTC')),
            $row->outcome === 'success',
            is_int($checked) ? $checked : 0,
        );
    }
}
