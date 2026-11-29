<?php

declare(strict_types=1);

use Modules\Shared\Application\Paginator;

it('computes total pages', function (int $total, int $size, int $expected): void {
    expect((new Paginator([], 1, $size, $total))->totalPages())->toBe($expected);
})->with([
    'spec example' => [240, 25, 10],
    'empty' => [0, 25, 0],
    'partial last page' => [251, 25, 11],
    'single item' => [1, 100, 1],
]);

it('renders the list meta block (02 §3)', function (): void {
    $paginator = new Paginator(['a', 'b'], 2, 25, 240);

    expect($paginator->meta())->toBe(['page' => ['number' => 2, 'size' => 25, 'total' => 240, 'total_pages' => 10]])
        ->and($paginator->items)->toBe(['a', 'b']);
});

it('rejects impossible page values', function (int $number, int $size, int $total): void {
    new Paginator([], $number, $size, $total);
})->throws(InvalidArgumentException::class)->with([
    'size zero' => [1, 0, 10],
    'page zero' => [0, 25, 10],
    'negative total' => [1, 25, -1],
]);
