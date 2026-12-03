<?php

declare(strict_types=1);

use Modules\Audit\Domain\ChangeSet;

pest()->group('control:LOG-03');

$never = static fn (string $field): bool => false;

it('keeps only the keys whose values differ', function () use ($never): void {
    $changes = ChangeSet::diff(
        ['name' => 'Ana', 'branch' => 'MNL', 'rate_ppm' => 300000],
        ['name' => 'Bea', 'branch' => 'MNL', 'rate_ppm' => 300000, 'title' => 'Cashier'],
        $never,
    );

    expect($changes)->toBe(['before' => ['name' => 'Ana'], 'after' => ['name' => 'Bea', 'title' => 'Cashier']]);
});

it('treats a type change as a change', function () use ($never): void {
    expect(ChangeSet::diff(['qty' => 1], ['qty' => '1'], $never))->toBe(['before' => ['qty' => 1], 'after' => ['qty' => '1']]);
});

it('returns null when nothing changed', function () use ($never): void {
    expect(ChangeSet::diff([], [], $never))->toBeNull()
        ->and(ChangeSet::diff(['a' => 1], ['a' => 1], $never))->toBeNull();
});

it('redacts fields the caller marks sensitive', function (): void {
    $changes = ChangeSet::diff(['birthdate' => '1990-01-01'], ['birthdate' => '1991-02-02'], fn (string $f): bool => $f === 'birthdate');

    expect($changes)->toBe(['before' => ['birthdate' => '[REDACTED]'], 'after' => ['birthdate' => '[REDACTED]']]);
});

it('always redacts secret-like keys, at any depth', function (string $key) use ($never): void {
    $changes = ChangeSet::diff([], [$key => 'synthetic-value', 'nested' => ['inner' => [$key => 'x']]], $never);

    expect($changes['after'][$key])->toBe('[REDACTED]')
        ->and($changes['after']['nested']['inner'][$key])->toBe('[REDACTED]');
})->with(['password', 'password_hash', 'secret', 'token', 'recovery_codes', 'tin_enc', 'pin_hash', 'PASSWORD', 'remember_token', 'client_secret']);

it('does not redact ordinary keys', function (): void {
    expect(ChangeSet::isAlwaysSensitive('name'))->toBeFalse()
        ->and(ChangeSet::isAlwaysSensitive('tokens_used'))->toBeFalse()
        ->and(ChangeSet::isAlwaysSensitive('hashtag'))->toBeFalse();
});
