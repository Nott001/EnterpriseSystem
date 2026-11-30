<?php

declare(strict_types=1);

use Modules\Identity\Domain\Users\EmailAddress;
use Modules\Identity\Domain\Users\Username;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

it('lowercases and trims usernames', function (): void {
    expect(Username::fromInput(' Ana.Cruz ')->value)->toBe('ana.cruz');
});

it('rejects usernames outside the pattern', function (string $input): void {
    expect(fn () => Username::fromInput($input))->toThrow(DomainRuleViolation::class);
})->with(['ab', 'ana cruz', str_repeat('a', 33), 'ana@cruz', 'añá']);

it('normalises emails', function (): void {
    expect(EmailAddress::normalise(' ANA@Example.TEST '))->toBe('ana@example.test');
});
