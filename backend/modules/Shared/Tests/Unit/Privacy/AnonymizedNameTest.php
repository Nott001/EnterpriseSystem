<?php

declare(strict_types=1);

use Modules\Shared\Application\Privacy\AnonymizedName;

it('is stable and eight lowercase hex characters', function (): void {
    $key = str_repeat('k', 32);
    $_ENV['BLIND_INDEX_KEY'] = $key;
    $_SERVER['BLIND_INDEX_KEY'] = $key;

    $ulid = '01KB0000000000000000000001';
    $name = AnonymizedName::for($ulid);

    expect($name)->toBe('ANONYMIZED-'.substr(hash_hmac('sha256', $ulid, $key), 0, 8))
        ->toMatch('/^ANONYMIZED-[0-9a-f]{8}$/')
        ->and(AnonymizedName::for($ulid))->toBe($name);
});

it('changes with the blind index key', function (): void {
    $ulid = '01KB0000000000000000000001';

    $key = str_repeat('k', 32);
    $_ENV['BLIND_INDEX_KEY'] = $_SERVER['BLIND_INDEX_KEY'] = $key;
    $first = AnonymizedName::for($ulid);

    $other = str_repeat('j', 32);
    $_ENV['BLIND_INDEX_KEY'] = $_SERVER['BLIND_INDEX_KEY'] = $other;

    expect(AnonymizedName::for($ulid))->not->toBe($first);
});
