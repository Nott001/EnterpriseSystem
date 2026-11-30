<?php

declare(strict_types=1);

use Modules\Identity\Domain\Mfa\Base32;

// RFC 4648 §10, without padding.
it('encodes and decodes the RFC 4648 vectors', function (string $plain, string $encoded): void {
    expect(Base32::encode($plain))->toBe($encoded)
        ->and(Base32::decode($encoded))->toBe($plain);
})->with([
    ['', ''],
    ['f', 'MY'],
    ['fo', 'MZXQ'],
    ['foo', 'MZXW6'],
    ['foob', 'MZXW6YQ'],
    ['fooba', 'MZXW6YTB'],
    ['foobar', 'MZXW6YTBOI'],
]);

it('decodes lowercase input and ignores padding', function (): void {
    expect(Base32::decode('mzxw6ytboi======'))->toBe('foobar');
});

it('rejects characters outside the alphabet', function (): void {
    expect(fn () => Base32::decode('MZXW1'))->toThrow(InvalidArgumentException::class);
});
