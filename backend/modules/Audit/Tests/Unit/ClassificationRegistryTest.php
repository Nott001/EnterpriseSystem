<?php

declare(strict_types=1);

use Modules\Audit\Application\InMemoryClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;

pest()->group('control:LOG-03');

it('classifies registered fields and defaults unknown ones to Internal', function (): void {
    $registry = new InMemoryClassificationRegistry;
    $registry->register('employee', ['birthdate' => FieldClassification::SPI, 'name' => FieldClassification::PI]);
    $registry->register('employee', ['branch' => FieldClassification::Public]);

    expect($registry->classify('employee', 'birthdate'))->toBe(FieldClassification::SPI)
        ->and($registry->classify('employee', 'name'))->toBe(FieldClassification::PI)
        ->and($registry->classify('employee', 'branch'))->toBe(FieldClassification::Public)
        ->and($registry->classify('employee', 'title'))->toBe(FieldClassification::Internal)
        ->and($registry->classify('product', 'birthdate'))->toBe(FieldClassification::Internal);
});

it('tells which classifications are redacted in the audit trail', function (): void {
    expect(FieldClassification::PI->isRedactedInAudit())->toBeTrue()
        ->and(FieldClassification::SPI->isRedactedInAudit())->toBeTrue()
        ->and(FieldClassification::Confidential->isRedactedInAudit())->toBeFalse()
        ->and(FieldClassification::Internal->isRedactedInAudit())->toBeFalse()
        ->and(FieldClassification::Public->isRedactedInAudit())->toBeFalse();
});

it('rejects a field map that is not classifications', function (): void {
    expect(fn () => (new InMemoryClassificationRegistry)->register('employee', ['name' => 'PI']))
        ->toThrow(InvalidArgumentException::class);
});
