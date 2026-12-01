<?php

declare(strict_types=1);

use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingType;

it('accepts values that match the type and bounds', function (SettingDefinition $definition, mixed $value, bool $accepted): void {
    expect($definition->accepts($value))->toBe($accepted);
})->with([
    'int in range' => [new SettingDefinition('pos', 'max_discount_ppm', SettingType::Int, 0, min: 0, max: 1000000), 250000, true],
    'int below min' => [new SettingDefinition('pos', 'max_discount_ppm', SettingType::Int, 0, min: 0, max: 1000000), -1, false],
    'int above max' => [new SettingDefinition('pos', 'max_discount_ppm', SettingType::Int, 0, min: 0, max: 1000000), 1000001, false],
    'int given float' => [new SettingDefinition('pos', 'max_discount_ppm', SettingType::Int, 0), 5.0, false],
    'int given numeric string' => [new SettingDefinition('pos', 'max_discount_ppm', SettingType::Int, 0), '5', false],
    'bool' => [new SettingDefinition('pos', 'require_pin', SettingType::Bool, false), true, true],
    'bool given int' => [new SettingDefinition('pos', 'require_pin', SettingType::Bool, false), 1, false],
    'string within length' => [new SettingDefinition('company', 'name', SettingType::String, 'Demo', min: 1, max: 10), 'Ñoño Shop', true],
    'string too long' => [new SettingDefinition('company', 'name', SettingType::String, 'Demo', min: 1, max: 10), str_repeat('a', 11), false],
    'string too short' => [new SettingDefinition('company', 'name', SettingType::String, 'Demo', min: 1, max: 10), '', false],
    'string given int' => [new SettingDefinition('company', 'name', SettingType::String, 'Demo'), 5, false],
    'enum allowed' => [new SettingDefinition('payroll', 'frequency', SettingType::Enum, 'semi_monthly', allowed: ['monthly', 'semi_monthly']), 'monthly', true],
    'enum not allowed' => [new SettingDefinition('payroll', 'frequency', SettingType::Enum, 'semi_monthly', allowed: ['monthly', 'semi_monthly']), 'weekly', false],
    'enum given int' => [new SettingDefinition('payroll', 'frequency', SettingType::Enum, 'monthly', allowed: ['monthly']), 1, false],
    'json array' => [new SettingDefinition('pos', 'tender_types', SettingType::Json, ['cash']), ['cash', 'card'], true],
    'json given scalar' => [new SettingDefinition('pos', 'tender_types', SettingType::Json, ['cash']), 'cash', false],
    'int restricted by allowed' => [new SettingDefinition('pos', 'copies', SettingType::Int, 1, allowed: [1, 2]), 3, false],
    'null is never valid' => [new SettingDefinition('pos', 'copies', SettingType::Int, 1), null, false],
]);

it('rejects a definition whose default breaks its own rules', function (): void {
    expect(fn () => new SettingDefinition('pos', 'copies', SettingType::Int, 9, min: 1, max: 3))
        ->toThrow(InvalidArgumentException::class);
});

it('requires allowed values for an enum', function (): void {
    expect(fn () => new SettingDefinition('payroll', 'frequency', SettingType::Enum, 'monthly'))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects min greater than max', function (): void {
    expect(fn () => new SettingDefinition('pos', 'copies', SettingType::Int, 1, min: 3, max: 1))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects group and key names that are not snake_case codes', function (string $group, string $key): void {
    expect(fn () => new SettingDefinition($group, $key, SettingType::Bool, false))->toThrow(InvalidArgumentException::class);
})->with([
    ['Pos', 'copies'],
    ['pos', 'Copies'],
    ['', 'copies'],
    ['pos', ''],
    [str_repeat('a', 33), 'copies'],
    ['pos', str_repeat('a', 65)],
]);

it('treats allowed on a Json setting as the items of a unique list', function (mixed $value, bool $accepted): void {
    $definition = new SettingDefinition('security', 'mfa_extra_roles', SettingType::Json, [], allowed: ['SUPERVISOR', 'CASHIER', 'EMPLOYEE']);

    expect($definition->accepts($value))->toBe($accepted);
})->with([
    'empty list' => [[], true],
    'one allowed role' => [['CASHIER'], true],
    'two allowed roles' => [['CASHIER', 'SUPERVISOR'], true],
    'duplicate' => [['CASHIER', 'CASHIER'], false],
    'role not allowed' => [['ADMIN'], false],
    'map instead of list' => [['a' => 'CASHIER'], false],
]);

it('explains why a value is refused', function (SettingDefinition $definition, mixed $value, ?string $message): void {
    expect($definition->violation($value))->toBe($message);
})->with([
    'int in range' => [new SettingDefinition('security', 'idle_minutes', SettingType::Int, 15, min: 5, max: 30), 10, null],
    'int out of range' => [new SettingDefinition('security', 'idle_minutes', SettingType::Int, 15, min: 5, max: 30), 31, 'Must be between 5 and 30.'],
    'int wrong type' => [new SettingDefinition('security', 'idle_minutes', SettingType::Int, 15, min: 5, max: 30), '10', 'Must be a whole number.'],
    'string too long' => [new SettingDefinition('company', 'trade_name', SettingType::String, '', max: 5), 'abcdef', 'Must be at most 5 characters.'],
    'string required' => [new SettingDefinition('company', 'legal_name', SettingType::String, 'X', min: 1, max: 5), '', 'Required.'],
    'string pattern' => [new SettingDefinition('company', 'tin', SettingType::String, '', max: 12, pattern: '/^(\d{9}|\d{12})?$/', patternMessage: 'TIN must be 9 or 12 digits.'), '12345678', 'TIN must be 9 or 12 digits.'],
    'enum' => [new SettingDefinition('regional', 'currency_display', SettingType::Enum, 'symbol', allowed: ['symbol', 'code']), 'name', 'Choose one of the listed options.'],
    'bool' => [new SettingDefinition('pos', 'flag', SettingType::Bool, false), 'yes', 'Must be true or false.'],
    'json list' => [new SettingDefinition('security', 'mfa_extra_roles', SettingType::Json, [], allowed: ['CASHIER']), ['ADMIN'], 'Choose only from the listed options, each once.'],
]);

it('marks a setting read-only for the settings API', function (): void {
    expect((new SettingDefinition('company', 'logo_key', SettingType::String, '', max: 100, readOnly: true))->readOnly)->toBeTrue();
});
