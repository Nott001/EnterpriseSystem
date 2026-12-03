<?php

declare(strict_types=1);

use Modules\Identity\Domain\Passwords\BreachedPasswordList;
use Modules\Identity\Domain\Passwords\PasswordContext;
use Modules\Identity\Domain\Passwords\PasswordPolicy;

pest()->group('control:AUTH-02');

function pwPolicy(): PasswordPolicy
{
    return new PasswordPolicy(new class implements BreachedPasswordList
    {
        public function contains(string $normalisedLowercase): bool
        {
            return $normalisedLowercase === 'password1234';
        }
    });
}

function pwCtx(): PasswordContext
{
    return new PasswordContext('ana.cruz', 'ana.cruz@example.test', 'Ana Maria Cruz');
}

it('accepts a long passphrase with spaces', function (): void {
    expect(pwPolicy()->violations('correct horse battery staple', pwCtx()))->toBe([]);
});

it('accepts any Unicode, counted in characters', function (): void {
    expect(pwPolicy()->violations('🐱🐶🐭🐹🐰🦊🐻🐼🐨🐯🦁🐮', pwCtx()))->toBe([]);
});

it('enforces 12 to 128 characters', function (): void {
    expect(pwPolicy()->violations(str_repeat('x', 11).'!', pwCtx()))->toBe([])
        ->and(pwPolicy()->violations(str_repeat('z', 11), pwCtx()))->toBe(['TOO_SHORT'])
        ->and(pwPolicy()->violations(str_repeat('z', 128), pwCtx()))->toBe([])
        ->and(pwPolicy()->violations(str_repeat('z', 129), pwCtx()))->toBe(['TOO_LONG']);
});

it('rejects breached passwords regardless of case and compatibility forms', function (string $pw): void {
    expect(pwPolicy()->violations($pw, pwCtx()))->toBe(['BREACHED']);
})->with(['password1234', 'PassWord1234', 'ｐａｓｓｗｏｒｄ１２３４']);

it('rejects passwords that contain personal information', function (string $pw): void {
    expect(pwPolicy()->violations($pw, pwCtx()))->toBe(['CONTAINS_PERSONAL_INFO']);
})->with([
    'username' => 'ana.cruz-is-here-2026',
    'username uppercase' => 'my ANA.CRUZ secret',
    'email local part' => 'ana.cruz@elsewhere!',
    'display-name word' => 'maria loves mangoes',
]);

it('ignores display-name words shorter than four letters', function (): void {
    expect(pwPolicy()->violations('ana went to the market', pwCtx()))->toBe([]);
});

it('works without an email', function (): void {
    expect(pwPolicy()->violations('correct horse battery staple', new PasswordContext('ana.cruz', null, 'Ana Cruz')))->toBe([]);
});
