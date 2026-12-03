<?php

declare(strict_types=1);

use Modules\Identity\Domain\Mfa\Base32;
use Modules\Identity\Domain\Mfa\Totp;

pest()->group('control:AUTH-05');

// RFC 6238 Appendix B, SHA-1, truncated to 6 digits.
function rfcSecret(): string
{
    return Base32::encode('12345678901234567890');
}

it('matches the RFC 6238 SHA-1 test vectors', function (int $time, string $code): void {
    expect((new Totp)->codeAt(rfcSecret(), intdiv($time, 30)))->toBe($code);
})->with([
    [59, '287082'],
    [1111111109, '081804'],
    [1111111111, '050471'],
    [1234567890, '005924'],
    [2000000000, '279037'],
    [20000000000, '353130'],
]);

it('accepts the previous, current and next step only', function (int $offset, bool $ok): void {
    $totp = new Totp;
    $now = 1_700_000_000;
    $code = $totp->codeAt(rfcSecret(), intdiv($now, 30) + $offset);

    expect($totp->verify(rfcSecret(), $code, $now, null) !== null)->toBe($ok);
})->with([
    'two steps back' => [-2, false],
    'one step back' => [-1, true],
    'current' => [0, true],
    'one step ahead' => [1, true],
    'two steps ahead' => [2, false],
]);

it('returns the matched step and rejects a replay of it', function (): void {
    $totp = new Totp;
    $now = 1_700_000_000;
    $step = intdiv($now, 30);
    $code = $totp->codeAt(rfcSecret(), $step);

    expect($totp->verify(rfcSecret(), $code, $now, null))->toBe($step)
        ->and($totp->verify(rfcSecret(), $code, $now, $step))->toBeNull()
        ->and($totp->verify(rfcSecret(), $totp->codeAt(rfcSecret(), $step - 1), $now, $step))->toBeNull();
});

it('rejects codes that are not six digits', function (string $code): void {
    expect((new Totp)->verify(rfcSecret(), $code, 1_700_000_000, null))->toBeNull();
})->with(['', '12345', '1234567', 'abcdef', ' 12345']);

it('generates a 160-bit base32 secret', function (): void {
    $secret = (new Totp)->generateSecret();

    expect($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and(strlen(Base32::decode($secret)))->toBe(20);
});

it('builds an otpauth URI that authenticator apps accept', function (): void {
    expect((new Totp)->otpauthUri('ERP-lite', 'ana.cruz', 'JBSWY3DPEHPK3PXP'))
        ->toBe('otpauth://totp/ERP-lite:ana.cruz?secret=JBSWY3DPEHPK3PXP&issuer=ERP-lite&algorithm=SHA1&digits=6&period=30');
});

it('encodes spaces and colons in the label', function (): void {
    expect((new Totp)->otpauthUri('ERP lite', 'a:b', 'JBSWY3DPEHPK3PXP'))
        ->toStartWith('otpauth://totp/ERP%20lite:a%3Ab?secret=JBSWY3DPEHPK3PXP&issuer=ERP%20lite&');
});
