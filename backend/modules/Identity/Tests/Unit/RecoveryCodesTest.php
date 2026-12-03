<?php

declare(strict_types=1);

use Modules\Identity\Domain\Mfa\RecoveryCodes;

pest()->group('control:AUTH-05');

it('generates ten unique codes in the XXXXX-XXXXX format', function (): void {
    $codes = RecoveryCodes::generate();

    expect($codes)->toHaveCount(10)
        ->and(array_unique($codes))->toHaveCount(10);
    foreach ($codes as $code) {
        expect($code)->toMatch('/^[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}$/');
    }
});

it('normalises what a person types', function (): void {
    expect(RecoveryCodes::normalise(' abcde-fghjk '))->toBe('ABCDE-FGHJK')
        ->and(RecoveryCodes::normalise('abcdefghjk'))->toBe('ABCDE-FGHJK');
});
