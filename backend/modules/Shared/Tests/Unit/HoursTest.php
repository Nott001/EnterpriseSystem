<?php

declare(strict_types=1);

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\Hours;

it('formats with two decimals', function (int $x100, string $expected): void {
    expect((new Hours($x100))->format())->toBe($expected);
})->with([
    [750, '7.50'],
    [0, '0.00'],
    [5, '0.05'],
    [99999, '999.99'],
]);

it('rejects hours outside 0.00 to 999.99', function (int $x100): void {
    try {
        new Hours($x100);
        $this->fail('Expected DomainRuleViolation');
    } catch (DomainRuleViolation $e) {
        expect($e->errorCode())->toBe('HOURS_OUT_OF_RANGE');
    }
})->with(['too many' => 100000, 'negative' => -1]);
