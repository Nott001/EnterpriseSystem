<?php

declare(strict_types=1);

use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;

function listQuerySpec(): ListQuerySpec
{
    return new ListQuerySpec(sortable: ['name', 'created_at'], filterable: ['status', 'from', 'to']);
}

/** @param array<string, mixed> $query */
function expectInvalidListQuery(array $query, string $parameter, ?ListQuerySpec $spec = null): void
{
    try {
        ListQuery::fromArray($query, $spec ?? listQuerySpec());
        test()->fail("Expected InvalidQueryParameter for {$parameter}");
    } catch (InvalidQueryParameter $e) {
        expect($e->errorCode())->toBe('INVALID_QUERY_PARAMETER')
            ->and($e->context())->toBe(['parameter' => $parameter])
            ->and($e->getMessage())->toContain($parameter);
    }
}

it('applies defaults', function (): void {
    $query = ListQuery::fromArray([], listQuerySpec());

    expect($query->pageNumber)->toBe(1)
        ->and($query->pageSize)->toBe(25)
        ->and($query->sort)->toBe([])
        ->and($query->filters)->toBe([])
        ->and($query->q)->toBeNull();
});

it('uses the default sort when none is given', function (): void {
    $query = ListQuery::fromArray([], new ListQuerySpec(['name', 'created_at'], [], '-created_at'));

    expect($query->sort)->toBe([['field' => 'created_at', 'dir' => 'desc']]);
});

it('parses page number and size from query strings', function (): void {
    $query = ListQuery::fromArray(['page' => ['number' => '3', 'size' => '100']], listQuerySpec());

    expect($query->pageNumber)->toBe(3)->and($query->pageSize)->toBe(100);
});

it('parses sort fields in order', function (): void {
    $query = ListQuery::fromArray(['sort' => '-name,created_at'], listQuerySpec());

    expect($query->sort)->toBe([
        ['field' => 'name', 'dir' => 'desc'],
        ['field' => 'created_at', 'dir' => 'asc'],
    ]);
});

it('parses whitelisted filters and q', function (): void {
    $query = ListQuery::fromArray(['filter' => ['status' => 'active', 'from' => '2026-01-01'], 'q' => ' ab '], listQuerySpec());

    expect($query->filters)->toBe(['status' => 'active', 'from' => '2026-01-01'])
        ->and($query->q)->toBe('ab');
});

it('ignores parameters it does not own', function (): void {
    expect(ListQuery::fromArray(['include' => 'x'], listQuerySpec())->pageNumber)->toBe(1);
});

it('rejects bad page sizes', function (mixed $size): void {
    expectInvalidListQuery(['page' => ['size' => $size]], 'page[size]');
})->with(['too large' => '101', 'zero' => '0', 'negative' => '-1', 'decimal' => '2.5', 'not a number' => 'ten', 'array' => [['1']]]);

it('rejects bad page numbers', function (mixed $number): void {
    expectInvalidListQuery(['page' => ['number' => $number]], 'page[number]');
})->with(['zero' => '0', 'negative' => '-1', 'exponent' => '1e3', 'full-width digits' => '１２', 'too long' => '1234567890', 'padded' => ' 2']);

it('rejects a page parameter that is not an object', function (): void {
    expectInvalidListQuery(['page' => '2'], 'page');
});

it('rejects unknown sort fields', function (string $sort): void {
    expectInvalidListQuery(['sort' => $sort], 'sort');
})->with(['not whitelisted' => 'password', 'one of several' => 'name,-password', 'empty segment' => 'name,,created_at', 'bare dash' => '-', 'empty' => '']);

it('rejects a sort that is not a string', function (): void {
    expectInvalidListQuery(['sort' => ['name']], 'sort');
});

it('rejects unknown filter fields', function (): void {
    expectInvalidListQuery(['filter' => ['password' => 'x']], 'filter[password]');
});

it('rejects non-string filter values', function (): void {
    expectInvalidListQuery(['filter' => ['status' => ['a', 'b']]], 'filter[status]');
});

it('rejects a filter parameter that is not an object', function (): void {
    expectInvalidListQuery(['filter' => 'active'], 'filter');
});

it('rejects q shorter than 2 characters', function (mixed $q): void {
    expectInvalidListQuery(['q' => $q], 'q');
})->with(['one char' => 'a', 'empty' => '', 'whitespace padded single' => '  a ', 'array' => [['ab']]]);

it('counts q length in characters, not bytes', function (): void {
    expect(ListQuery::fromArray(['q' => 'ñé'], listQuerySpec())->q)->toBe('ñé');
});

it('rejects q longer than 100 characters', function (): void {
    expectInvalidListQuery(['q' => str_repeat('a', 101)], 'q');
});

it('accepts integer page values', function (): void {
    $query = ListQuery::fromArray(['page' => ['number' => 2, 'size' => 10]], listQuerySpec());

    expect($query->pageNumber)->toBe(2)->and($query->pageSize)->toBe(10);
});
