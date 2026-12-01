<?php

declare(strict_types=1);

use Modules\Employees\Domain\EmployeeNumberPattern;

it('renders the default pattern', function (): void {
    $pattern = EmployeeNumberPattern::parse('EMP-{YYYY}-{seq:4}');

    expect($pattern->render(2026, 1))->toBe('EMP-2026-0001')
        ->and($pattern->render(2026, 42))->toBe('EMP-2026-0042')
        ->and($pattern->render(2027, 9999))->toBe('EMP-2027-9999');
});

it('grows past the width instead of truncating', function (): void {
    expect(EmployeeNumberPattern::parse('EMP-{YYYY}-{seq:4}')->render(2026, 10000))->toBe('EMP-2026-10000');
});

it('supports {YY} and other widths', function (): void {
    expect(EmployeeNumberPattern::parse('{YY}{seq:3}')->render(2026, 7))->toBe('26007')
        ->and(EmployeeNumberPattern::parse('HR/{seq:6}')->render(2026, 7))->toBe('HR/000007');
});

it('rejects a pattern the settings rule would reject', function (string $raw): void {
    expect(fn () => EmployeeNumberPattern::parse($raw))->toThrow(InvalidArgumentException::class);
})->with(['EMP-{YYYY}', '{seq:2}', '{seq:3}{seq:3}', 'emp-{seq:4}', '']);

it('refuses a number that no longer fits in 20 characters', function (): void {
    expect(fn () => EmployeeNumberPattern::parse('EMPLOYEE-NO-{seq:6}')->render(2026, 100_000_000))->toThrow(OverflowException::class);
});
