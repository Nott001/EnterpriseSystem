<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;

/**
 * The settings Spec 06 manages through the Settings pages (spec 06 §2, ADR 026). Identity reads the security
 * group; the frontend reads regional through /auth/me. Bounds here are the server-side authority; the UI gets
 * them from GET /settings/schema.
 */
final class CoreSettings
{
    /** Groups shown on the Settings pages, in tab order. `pos` is defined by Sales (spec 09, ADR 030 item 10); `payroll` by Payroll (spec 10, ADR 034 item 8). */
    public const GROUPS = ['company', 'regional', 'security', 'privacy', 'pos', 'payroll'];

    /** Roles an administrator may add to the MFA requirement; the seeded MFA roles are always required. */
    public const OPTIONAL_MFA_ROLES = ['SUPERVISOR', 'CASHIER', 'EMPLOYEE'];

    public const DATE_FORMATS = ['YYYY-MM-DD', 'MM/DD/YYYY', 'DD/MM/YYYY', 'MMM D, YYYY'];

    private const EMAIL_PATTERN = '/^$|^[^@\s]{1,64}@[^@\s]+\.[^@\s]+$/u';

    public static function register(SettingsSchema $schema): void
    {
        $string = fn (string $group, string $key, int $max, string $default = '', int $min = 0, ?string $pattern = null, ?string $message = null, bool $readOnly = false) => $schema->define(
            new SettingDefinition($group, $key, SettingType::String, $default, min: $min, max: $max, pattern: $pattern, patternMessage: $message, readOnly: $readOnly),
        );

        $string('company', 'legal_name', 200, 'Company name', min: 1);
        $string('company', 'trade_name', 200);
        $string('company', 'address', 500);
        $string('company', 'tin', 12, pattern: '/^(\d{9}|\d{12})?$/', message: 'TIN must be 9 or 12 digits.');
        $string('company', 'contact_email', 254, pattern: self::EMAIL_PATTERN, message: 'Enter an email address like name@example.com.');
        $string('company', 'contact_phone', 32);
        $string('company', 'receipt_header', 500);
        $string('company', 'receipt_footer', 500);
        $string('company', 'logo_key', 100, readOnly: true);

        $schema->define(new SettingDefinition('regional', 'timezone', SettingType::Enum, 'Asia/Manila', allowed: \DateTimeZone::listIdentifiers()));
        $schema->define(new SettingDefinition('regional', 'date_format', SettingType::Enum, 'MMM D, YYYY', allowed: self::DATE_FORMATS));
        $schema->define(new SettingDefinition('regional', 'currency_display', SettingType::Enum, 'symbol', allowed: ['symbol', 'code']));

        // SESS-03, AUTH-04, AUTH-02, AUTH-05 (ADR 026 items 4 and 5).
        $int = fn (string $key, int $default, int $min, int $max) => $schema->define(
            new SettingDefinition('security', $key, SettingType::Int, $default, min: $min, max: $max),
        );
        $int('idle_minutes', 15, 5, 30);
        $int('absolute_hours', 12, 1, 12);
        $int('cashier_idle_minutes', 15, 5, 30);
        $int('lockout_threshold', 5, 3, 10);
        $int('password_min_length', 12, 12, 64);
        $schema->define(new SettingDefinition('security', 'mfa_extra_roles', SettingType::Json, [], allowed: self::OPTIONAL_MFA_ROLES));

        // DATA-08.
        $string('privacy', 'dpo_name', 200);
        $string('privacy', 'dpo_contact', 254);
        $string('privacy', 'npc_registration_no', 64);
    }
}
