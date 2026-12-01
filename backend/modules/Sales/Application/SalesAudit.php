<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;

/** Audits POS events (LOG-03): shift open and close with variance, voids, refunds, reprints, authorizations. */
final readonly class SalesAudit
{
    public const SHIFT = 'pos_shift';

    public const SALE = 'pos_sale';

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(string $action, string $type, string $ulid, array $before = [], array $after = [], ?string $reason = null, AuditOutcome $outcome = AuditOutcome::Success): void
    {
        $this->audit->record($action, new AuditSubject($type, $ulid), $before, $after, $reason, $outcome);
    }
}
