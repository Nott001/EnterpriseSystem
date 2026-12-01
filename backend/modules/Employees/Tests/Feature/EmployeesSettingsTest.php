<?php

declare(strict_types=1);

use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Settings\Contracts\SettingsSchema;

it('defines the employees settings group with its defaults and bounds (ADR 028 item 5)', function (): void {
    $schema = app(SettingsSchema::class);
    $pattern = $schema->definition('employees', 'number_pattern');
    $age = $schema->definition('employees', 'min_hire_age');

    expect($pattern->default)->toBe('EMP-{YYYY}-{seq:4}')
        ->and($pattern->max)->toBe(20)
        ->and([$age->default, $age->min, $age->max])->toBe([18, 15, 30]);
});

it('accepts number patterns with one {seq:N} and the allowed tokens', function (string $value): void {
    expect(app(SettingsSchema::class)->definition('employees', 'number_pattern')->violation($value))->toBeNull();
})->with(['EMP-{YYYY}-{seq:4}', '{YY}{seq:3}', 'HR/{seq:6}', 'E_{YYYY}_{seq:5}']);

it('rejects number patterns without exactly one {seq:3..6}, with other tokens or characters, or over 20 characters', function (string $value): void {
    expect(app(SettingsSchema::class)->definition('employees', 'number_pattern')->violation($value))->not->toBeNull();
})->with([
    'no sequence' => 'EMP-{YYYY}',
    'two sequences' => '{seq:3}-{seq:3}',
    'width 2' => 'EMP-{seq:2}',
    'width 7' => 'EMP-{seq:7}',
    'unknown token' => 'EMP-{MM}-{seq:4}',
    'lower case' => 'emp-{seq:4}',
    'space' => 'EMP {seq:4}',
    '21 characters' => 'EMPLOYEE-NO-{seq:4}XY',
]);

it('classifies employee fields for audit redaction: SPI and PI redacted, pay amounts kept', function (): void {
    $registry = app(ClassificationRegistry::class);

    expect($registry->classify('employee', 'tin'))->toBe(FieldClassification::SPI)
        ->and($registry->classify('employee', 'mobile'))->toBe(FieldClassification::PI)
        ->and($registry->classify('employee', 'basic_rate_centavos'))->toBe(FieldClassification::Confidential)
        ->and($registry->classify('employee', 'basic_rate_centavos')->isRedactedInAudit())->toBeFalse();
});

it('keeps the null employee lookup as Identity\'s fallback until Employees binds one', function (): void {
    expect(app(EmployeeLookup::class))->toBeInstanceOf(EmployeeLookup::class);
});
