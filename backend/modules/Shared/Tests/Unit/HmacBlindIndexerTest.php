<?php

declare(strict_types=1);

use Modules\Shared\Infrastructure\Security\HmacBlindIndexer;

pest()->group('control:CRY-03');

const BIDX_KEY_A = '0123456789abcdef0123456789abcdef';

it('produces a stable hex HMAC-SHA256', function (): void {
    expect((new HmacBlindIndexer(BIDX_KEY_A))->index('ana@example.test'))
        ->toBe(hash_hmac('sha256', 'ana@example.test', BIDX_KEY_A))
        ->toMatch('/^[0-9a-f]{64}$/');
});

it('changes with the key', function (): void {
    expect((new HmacBlindIndexer(BIDX_KEY_A))->index('x'))->not->toBe((new HmacBlindIndexer(strrev(BIDX_KEY_A)))->index('x'));
});

it('refuses a missing or short key', function (string $key): void {
    expect(fn () => new HmacBlindIndexer($key))->toThrow(RuntimeException::class);
})->with(['', str_repeat('k', 31)]);
