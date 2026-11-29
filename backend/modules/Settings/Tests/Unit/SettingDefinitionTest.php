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
