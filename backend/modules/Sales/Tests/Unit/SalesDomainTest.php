<?php

declare(strict_types=1);

use Modules\Sales\Domain\CashLedger;
use Modules\Sales\Domain\Denominations;
use Modules\Sales\Domain\PanDetector;
use Modules\Sales\Domain\ReceiptNumber;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

it('finds a Luhn-valid card number of 13 to 19 digits, with or without separators', function (string $text): void {
    expect(PanDetector::contains($text))->toBeTrue();
})->with([
    'visa 16' => 'paid with 4111111111111111 today',
    'spaces' => 'card 4111 1111 1111 1111',
    'dashes' => '5500-0000-0000-0004',
    'amex 15' => '378282246310005',
    '13 digits' => '4222222222222',
    '19 digits' => '6011000000000000001',
]);

it('ignores digit runs that are too short, too long or fail Luhn', function (string $text): void {
    expect(PanDetector::contains($text))->toBeFalse();
})->with([
    'luhn fails' => '4111111111111112',
    '12 digits' => '411111111116',
    '20 digits' => '41111111111111111113',
    'phone' => '+63 917 123 4567',
    'receipt' => 'T01-00000042',
    'plain words' => 'Customer changed their mind',
]);

it('throws PAN_DETECTED with the field name only', function (): void {
    PanDetector::assertClean(['reason' => 'ok', 'note' => 'card 4111111111111111']);
})->throws(DomainRuleViolation::class, 'card number');

it('totals a denomination count and refuses unknown denominations or negative counts', function (): void {
    expect(Denominations::total([100000 => 2, 2000 => 3, 25 => 4]))->toBe(206100);

    expect(fn () => Denominations::total([10 => 1]))->toThrow(DomainRuleViolation::class)
        ->and(fn () => Denominations::total([100 => -1]))->toThrow(DomainRuleViolation::class);
});

it('computes expected cash from the float and the ledger (spec 09 §4)', function (): void {
    $ledger = new CashLedger(200000);
    $ledger->add('sale_in', 100000);
    $ledger->add('change_out', 42250);
    $ledger->add('refund_out', 13370);
    $ledger->add('paid_in', 5000);
    $ledger->add('paid_out', 15000);
    $ledger->add('void_out', 1000);

    expect($ledger->expected())->toBe(233380);
});

it('formats receipt numbers as {terminal_code}-{seq:8}', function (): void {
    expect(ReceiptNumber::format('T01', 42))->toBe('T01-00000042')
        ->and(ReceiptNumber::format('BAR2', 123456789))->toBe('BAR2-123456789');
});
