<?php

declare(strict_types=1);

use Modules\Catalog\Domain\SnapshotHasher;

it('ignores object key order but not list order', function (): void {
    $a = ['b' => 1, 'a' => ['y' => 2, 'x' => [3, 4]]];
    $b = ['a' => ['x' => [3, 4], 'y' => 2], 'b' => 1];
    $c = ['a' => ['x' => [4, 3], 'y' => 2], 'b' => 1];

    expect(SnapshotHasher::hash($a))->toBe(SnapshotHasher::hash($b))
        ->and(SnapshotHasher::hash($a))->not->toBe(SnapshotHasher::hash($c))
        ->and(SnapshotHasher::canonicalJson($a))->toBe('{"a":{"x":[3,4],"y":2},"b":1}')
        ->and(SnapshotHasher::hash($a))->toMatch('/^[0-9a-f]{64}$/');
});
