<?php

declare(strict_types=1);

use Modules\Audit\Domain\AuditChain;

pest()->group('control:LOG-02');

it('sorts keys recursively and keeps list order', function (): void {
    expect(AuditChain::canonicalJson(['b' => 1, 'a' => ['d' => 2, 'c' => 3]]))->toBe('{"a":{"c":3,"d":2},"b":1}')
        ->and(AuditChain::canonicalJson(['z' => [3, 1, 2], 'y' => []]))->toBe('{"y":[],"z":[3,1,2]}');
});

it('writes slashes and unicode unescaped', function (): void {
    expect(AuditChain::canonicalJson(['a' => 'x/y Ñ']))->toBe('{"a":"x/y Ñ"}');
});

it('formats timestamps as UTC with microseconds', function (): void {
    $manila = new DateTimeImmutable('2026-11-30 16:15:30.123456', new DateTimeZone('Asia/Manila'));

    expect(AuditChain::canonicalJson(['occurred_at' => $manila]))->toBe('{"occurred_at":"2026-11-30T08:15:30.123456Z"}');
});

it('rejects values that have no canonical form', function (): void {
    expect(fn () => AuditChain::canonicalJson(['x' => new stdClass]))->toThrow(InvalidArgumentException::class);
});

it('hashes a fixed row to a known value, ignoring id and hash', function (): void {
    $row = [
        'id' => 7,
        'hash' => 'ignored',
        'ulid' => '01KB0000000000000000000001',
        'occurred_at' => new DateTimeImmutable('2026-11-30T08:15:30.123456Z'),
        'action' => 'employee.updated',
        'changes' => ['before' => ['name' => 'Ana'], 'after' => ['name' => 'Bea/Ñ']],
        'prev_hash' => AuditChain::GENESIS_HASH,
        'reason' => null,
        'outcome' => 'success',
    ];

    expect(AuditChain::hash(AuditChain::GENESIS_HASH, $row))
        ->toBe('91996f81412e28446f261489dd0f8d45d202460aab037563703ef63f34128709');
});

it('changes the hash when any hashed field or the previous hash changes', function (): void {
    $row = ['ulid' => '01KB0000000000000000000001', 'reason' => 'a'];
    $base = AuditChain::hash(AuditChain::GENESIS_HASH, $row);

    expect(AuditChain::hash(AuditChain::GENESIS_HASH, [...$row, 'reason' => 'b']))->not->toBe($base)
        ->and(AuditChain::hash(str_repeat('1', 64), $row))->not->toBe($base)
        ->and(AuditChain::GENESIS_HASH)->toBe(str_repeat('0', 64));
});
