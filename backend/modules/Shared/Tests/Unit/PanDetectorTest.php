<?php

declare(strict_types=1);

use Modules\Shared\Domain\PanDetector;

pest()->group('control:PCI-02', 'control:VAL-08');

it('finds card numbers that pass Luhn in free text (VAL-08, PCI-02)', function (string $text, bool $found): void {
    expect(PanDetector::containsPan($text))->toBe($found);
})->with([
    'plain 16 digits' => ['4111111111111111', true],
    'spaced' => ['Card 4111 1111 1111 1111 thanks', true],
    'dashed' => ['4111-1111-1111-1111', true],
    'amex 15' => ['378282246310005', true],
    'fails Luhn' => ['4111 1111 1111 1112', false],
    '12-digit TIN' => ['TIN 123456789000', false],
    'phone number' => ['+63 917 123 4567', false],
    'two short numbers' => ['Call 0917 1234 or 0918 5678', false],
    'empty' => ['', false],
    '19 digits passing Luhn' => ['4000000000000000006', true],
    '20-digit reference' => ['Ref 41111111111111110000', false],
]);
