<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Modules\Identity\Contracts\AccountSecurity;
use Modules\Reporting\Contracts\DashboardWidget;

/** The user's own security posture (spec 06 §2): MFA, the previous sign-in and open sessions. */
final readonly class SecurityWidget implements DashboardWidget
{
    public function __construct(private AccountSecurity $security) {}

    public function key(): string
    {
        return 'security';
    }

    public function permission(): string
    {
        return 'self.profile';
    }

    public function data(string $userUlid): array
    {
        $s = $this->security->summary($userUlid);

        return [
            'mfa_enrolled' => $s->mfaEnrolled ?? false,
            'mfa_required' => $s->mfaRequired ?? false,
            'previous_login_at' => $s?->previousLoginAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'previous_login_ip' => $s?->previousLoginIp,
            'active_sessions' => $s->activeSessions ?? 0,
        ];
    }
}
