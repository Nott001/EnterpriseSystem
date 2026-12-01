<?php

declare(strict_types=1);

use Modules\Employees\Domain\GovernmentId;
use Modules\Employees\Domain\GovernmentIdKind;
use Modules\Employees\Domain\InvalidGovernmentId;

it('normalises each kind to digits and formats it for display', function (GovernmentIdKind $kind, string $input, string $digits, string $display): void {
    $id = GovernmentId::fromInput($kind, $input);

    expect($id->digits)->toBe($digits)
        ->and($id->display())->toBe($display)
        ->and($id->lastFour())->toBe(substr($digits, -4));
})->with([
    'SSS' => [GovernmentIdKind::Sss, '34-5678901-2', '3456789012', '34-5678901-2'],
    'SSS with spaces' => [GovernmentIdKind::Sss, ' 34 5678901 2 ', '3456789012', '34-5678901-2'],
    'TIN 9' => [GovernmentIdKind::Tin, '123-456-789', '123456789', '123-456-789'],
    'TIN 12' => [GovernmentIdKind::Tin, '123456789000', '123456789000', '123-456-789-000'],
    'PhilHealth' => [GovernmentIdKind::PhilHealth, '12-345678901-2', '123456789012', '12-345678901-2'],
    'Pag-IBIG' => [GovernmentIdKind::PagIbig, '1234-5678-9012', '123456789012', '1234-5678-9012'],
]);

it('rejects wrong lengths and other characters with a message naming the format', function (GovernmentIdKind $kind, string $input): void {
    expect(fn () => GovernmentId::fromInput($kind, $input))->toThrow(InvalidGovernmentId::class);
})->with([
    'SSS short' => [GovernmentIdKind::Sss, '12-345'],
    'SSS letters' => [GovernmentIdKind::Sss, '34-567890A-2'],
    'TIN 10 digits' => [GovernmentIdKind::Tin, '1234567890'],
    'TIN with dots' => [GovernmentIdKind::Tin, '123.456.789'],
    'PhilHealth 11' => [GovernmentIdKind::PhilHealth, '12345678901'],
    'Pag-IBIG 13' => [GovernmentIdKind::PagIbig, '1234567890123'],
    'empty' => [GovernmentIdKind::Tin, ''],
    'full-width digits' => [GovernmentIdKind::Tin, '１２３４５６７８９'],
]);

it('indexes a TIN by its first 9 digits so the branch code does not hide a duplicate (ADR 028 item 6)', function (): void {
    expect(GovernmentId::fromInput(GovernmentIdKind::Tin, '123-456-789')->blindIndexInput())
        ->toBe(GovernmentId::fromInput(GovernmentIdKind::Tin, '123-456-789-001')->blindIndexInput())
        ->and(GovernmentId::fromInput(GovernmentIdKind::Sss, '3456789012')->blindIndexInput())->toBe('sss:3456789012');
});

it('gives the field message for the API', function (): void {
    try {
        GovernmentId::fromInput(GovernmentIdKind::Sss, '12');
    } catch (InvalidGovernmentId $e) {
        expect($e->getMessage())->toBe('Enter the SSS number as ##-#######-# (10 digits).');
    }
});
