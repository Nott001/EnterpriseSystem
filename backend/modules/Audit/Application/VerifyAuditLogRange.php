<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Illuminate\Support\Facades\Log;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Shared\Application\TransactionManager;

/**
 * The viewer's "Verify chain" (LOG-02, LOG-03): checks a time range, records audit.verified (success or failed) and,
 * when a row is bad, raises the AUDIT_CHAIN_INVALID security alert (ADR 022). The alert carries no personal data.
 */
final readonly class VerifyAuditLogRange
{
    public const ALERT = 'AUDIT_CHAIN_INVALID';

    public function __construct(
        private VerifyAuditChainRange $verify,
        private AuditLogger $audit,
        private AuditContextProvider $context,
        private TransactionManager $tx,
    ) {}

    public function __invoke(\DateTimeImmutable $from, \DateTimeImmutable $to): ChainVerification
    {
        $result = ($this->verify)($from, $to);
        $utc = new \DateTimeZone('UTC');

        $this->audit->record(
            'audit.verified',
            after: [
                'from' => $from->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
                'to' => $to->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
                'valid' => $result->ok,
                'checked' => $result->rowsChecked,
                'first_invalid_id' => $result->brokenAtUlid,
            ],
            reason: $result->reason,
            outcome: $result->ok ? AuditOutcome::Success : AuditOutcome::Failed,
        );

        if (! $result->ok) {
            $traceId = $this->context->context()->traceId;
            $this->tx->afterCommit(static function () use ($traceId): void {
                Log::alert('Security alert '.self::ALERT, ['security_alert' => self::ALERT, 'trace_id' => $traceId]);
            });
        }

        return $result;
    }
}
