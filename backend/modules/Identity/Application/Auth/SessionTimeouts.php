<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Settings\Contracts\SettingsReader;

/** Idle and absolute session limits from Settings (SESS-03, ADR 021), in seconds. */
final readonly class SessionTimeouts
{
    public const CASHIER_ROLE = 'CASHIER';

    public function __construct(private SettingsReader $settings, private RoleRepository $roles) {}

    public function idleSeconds(?int $userId): int
    {
        $cashier = $userId !== null
            && array_filter($this->roles->rolesOf($userId), fn ($r) => $r->code === self::CASHIER_ROLE) !== [];
        $minutes = $this->settings->get('security', $cashier ? 'cashier_idle_minutes' : 'idle_minutes');

        return (is_int($minutes) ? $minutes : 15) * 60;
    }

    public function absoluteSeconds(): int
    {
        $hours = $this->settings->get('security', 'absolute_hours');

        return (is_int($hours) ? $hours : 12) * 3600;
    }
}
