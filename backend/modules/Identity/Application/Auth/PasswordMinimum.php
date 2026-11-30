<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Modules\Identity\Domain\Passwords\PasswordPolicy;
use Modules\Settings\Contracts\SettingsReader;

/** AUTH-02 minimum length from security.password_min_length (12–64, ADR 026 item 4); never below 12. */
final readonly class PasswordMinimum
{
    public function __construct(private SettingsReader $settings) {}

    public function length(): int
    {
        $value = $this->settings->get('security', 'password_min_length');

        return max(PasswordPolicy::MIN, is_int($value) ? $value : PasswordPolicy::MIN);
    }
}
