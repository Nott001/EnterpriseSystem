<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Audit\Application\VerifyAuditChain;
use Modules\Audit\Application\VerifyAuditLogRange;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;

/** Checks the audit hash chain (LOG-02) and records the result (LOG-03). */
final class VerifyAuditChainCommand extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Verify the audit log hash chain.';

    public function handle(VerifyAuditChain $verify, AuditLogger $audit): int
    {
        $result = $verify();

        if ($result->ok) {
            $audit->record('audit.verified', after: ['rows_checked' => $result->rowsChecked]);
            $this->line("Audit chain OK ({$result->rowsChecked} rows)");

            return self::SUCCESS;
        }

        $audit->record(
            'audit.verified',
            after: [
                'rows_checked' => $result->rowsChecked,
                'broken_at_id' => $result->brokenAtId,
                'broken_at_ulid' => $result->brokenAtUlid,
            ],
            reason: $result->reason,
            outcome: AuditOutcome::Failed,
        );
        // LOG-05, ADR 022: CloudWatch turns this record into an email.
        Log::alert('Security alert '.VerifyAuditLogRange::ALERT, ['security_alert' => VerifyAuditLogRange::ALERT]);
        $this->error(sprintf(
            'Audit chain broken at row %d (%s): %s',
            $result->brokenAtId ?? 0,
            $result->brokenAtUlid ?? 'missing',
            $result->reason ?? 'UNKNOWN',
        ));

        return self::FAILURE;
    }
}
