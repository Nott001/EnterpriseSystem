<?php

declare(strict_types=1);

namespace App\Adapters;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Settings\Contracts\SettingsAuditTrail;

/** Lets Settings write audit rows without depending on the Audit module (01 §2). */
final readonly class AuditLoggerSettingsTrail implements SettingsAuditTrail
{
    public function __construct(private AuditLogger $logger) {}

    public function record(string $action, string $subjectType, ?string $subjectUlid, array $before, array $after): void
    {
        $this->logger->record($action, new AuditSubject($subjectType, $subjectUlid), $before, $after);
    }
}
