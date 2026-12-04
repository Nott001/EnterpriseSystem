<?php

declare(strict_types=1);

use Modules\Settings\Application\CoreSettings;
use Modules\Settings\Application\InMemorySettingsSchema;
use Modules\Settings\Contracts\SettingType;

function coreSchema(): InMemorySettingsSchema
{
    $schema = new InMemorySettingsSchema;
    CoreSettings::register($schema);

    return $schema;
}

it('defines the four spec 06 groups with their keys', function (): void {
    $schema = coreSchema();
    $keys = fn (string $g) => array_map(fn ($d) => $d->key, $schema->group($g));

    expect(CoreSettings::GROUPS)->toBe(['company', 'regional', 'security', 'privacy', 'pos', 'payroll']) // pos: spec 09; payroll: spec 10
        ->and($keys('company'))->toBe(['legal_name', 'trade_name', 'address', 'tin', 'contact_email', 'contact_phone', 'receipt_header', 'receipt_footer', 'logo_key'])
        ->and($keys('regional'))->toBe(['timezone', 'date_format', 'currency_display'])
        ->and($keys('security'))->toBe(['idle_minutes', 'absolute_hours', 'cashier_idle_minutes', 'lockout_threshold', 'password_min_length', 'mfa_extra_roles'])
        ->and($keys('privacy'))->toBe(['dpo_name', 'dpo_contact', 'npc_registration_no']);
});

it('bounds the security policy as spec 06 and ADR 026 say', function (string $key, int $default, int $min, int $max): void {
    $d = coreSchema()->definition('security', $key);

    expect([$d->type, $d->default, $d->min, $d->max])->toBe([SettingType::Int, $default, $min, $max]);
})->with([
    ['idle_minutes', 15, 5, 30],
    ['absolute_hours', 12, 1, 12],
    ['cashier_idle_minutes', 15, 5, 30],
    ['lockout_threshold', 5, 3, 10],
    ['password_min_length', 12, 12, 64],
]);

it('lets only the optional roles be added to MFA', function (): void {
    $d = coreSchema()->definition('security', 'mfa_extra_roles');

    expect($d->default)->toBe([])
        ->and($d->accepts(['CASHIER', 'EMPLOYEE']))->toBeTrue()
        ->and($d->accepts(['SUPERVISOR']))->toBeFalse()
        ->and($d->accepts(['ADMIN']))->toBeFalse();
});

it('validates the TIN, email and regional choices', function (): void {
    $schema = coreSchema();

    expect($schema->definition('company', 'tin')->violation('123456789'))->toBeNull()
        ->and($schema->definition('company', 'tin')->violation('123456789000'))->toBeNull()
        ->and($schema->definition('company', 'tin')->violation(''))->toBeNull()
        ->and($schema->definition('company', 'tin')->violation('1234567890'))->toBe('TIN must be 9 or 12 digits.')
        ->and($schema->definition('company', 'contact_email')->violation('not-an-email'))->toBe('Enter an email address like name@example.com.')
        ->and($schema->definition('company', 'logo_key')->readOnly)->toBeTrue()
        ->and($schema->definition('regional', 'timezone')->default)->toBe('Asia/Manila')
        ->and($schema->definition('regional', 'timezone')->accepts('Europe/London'))->toBeTrue()
        ->and($schema->definition('regional', 'timezone')->accepts('Mars/Base'))->toBeFalse()
        ->and($schema->definition('regional', 'date_format')->default)->toBe('MMM D, YYYY')
        ->and($schema->definition('regional', 'currency_display')->allowed)->toBe(['symbol', 'code']);
});
