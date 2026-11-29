<?php

declare(strict_types=1);

use Modules\Audit\Application\ChainHead;
use Modules\Audit\Application\VerifyAuditChain;
use Modules\Audit\Tests\Support\InMemoryAuditLogStore;

function seededAuditStore(int $count): InMemoryAuditLogStore
{
    $store = new InMemoryAuditLogStore;
    for ($i = 1; $i <= $count; $i++) {
        $store->append([
            'ulid' => sprintf('01KB%022d', $i),
            'occurred_at' => new DateTimeImmutable('2026-11-30T00:00:00Z'),
            'action' => 'test.event',
            'reason' => null,
        ]);
    }

    return $store;
}

it('passes an empty chain', function (): void {
    $result = (new VerifyAuditChain(new InMemoryAuditLogStore))();

    expect($result->ok)->toBeTrue()->and($result->rowsChecked)->toBe(0)->and($result->reason)->toBeNull();
});

it('passes an intact chain across several batches', function (): void {
    $result = (new VerifyAuditChain(seededAuditStore(7), batchSize: 3))();

    expect($result->ok)->toBeTrue()
        ->and($result->rowsChecked)->toBe(7)
        ->and($result->brokenAtId)->toBeNull()
        ->and($result->brokenAtUlid)->toBeNull();
});

it('names the row whose content was changed', function (): void {
    $store = seededAuditStore(5);
    $store->rows[3]['reason'] = 'tampered';

    $result = (new VerifyAuditChain($store))();

    expect($result->ok)->toBeFalse()
        ->and($result->reason)->toBe('HASH_MISMATCH')
        ->and($result->brokenAtId)->toBe(3)
        ->and($result->brokenAtUlid)->toBe($store->rows[3]['ulid'])
        ->and($result->rowsChecked)->toBe(3);
});

it('names the row after a deleted one', function (): void {
    $store = seededAuditStore(5);
    unset($store->rows[4]);

    $result = (new VerifyAuditChain($store, batchSize: 2))();

    expect($result->ok)->toBeFalse()->and($result->reason)->toBe('PREV_HASH_MISMATCH')->and($result->brokenAtId)->toBe(5);
});

it('detects a first row that does not start from genesis', function (): void {
    $store = seededAuditStore(3);
    unset($store->rows[1]);

    expect((new VerifyAuditChain($store))()->brokenAtId)->toBe(2);
});

it('detects a deleted last row through the chain head', function (): void {
    $store = seededAuditStore(4);
    unset($store->rows[4]);

    $result = (new VerifyAuditChain($store))();

    expect($result->ok)->toBeFalse()
        ->and($result->reason)->toBe('HEAD_MISMATCH')
        ->and($result->brokenAtId)->toBe(4)
        ->and($result->brokenAtUlid)->toBeNull()
        ->and($result->rowsChecked)->toBe(3);
});

it('detects a head whose hash does not match the last row', function (): void {
    $store = seededAuditStore(2);
    $store->head = new ChainHead(2, str_repeat('f', 64));

    $result = (new VerifyAuditChain($store))();

    expect($result->reason)->toBe('HEAD_MISMATCH')
        ->and($result->brokenAtId)->toBe(2)
        ->and($result->brokenAtUlid)->toBe($store->rows[2]['ulid']);
});

it('detects a head pointing at rows when the table is empty', function (): void {
    $store = new InMemoryAuditLogStore;
    $store->head = new ChainHead(9, str_repeat('f', 64));

    $result = (new VerifyAuditChain($store))();

    expect($result->reason)->toBe('HEAD_MISMATCH')->and($result->brokenAtId)->toBe(9)->and($result->rowsChecked)->toBe(0);
});
