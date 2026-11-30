<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Modules\Shared\Application\Exceptions\InvalidQueryParameter;

/**
 * Validated list query parameters (02 §2): `page[number]`, `page[size]` (default 25, max 100),
 * `sort=field,-other`, `filter[field]=value` and `q` (2–100 characters). Anything invalid
 * throws InvalidQueryParameter naming the parameter. Parameters it does not own are ignored.
 */
final readonly class ListQuery
{
    public const int DEFAULT_PAGE_SIZE = 25;

    public const int MAX_PAGE_SIZE = 100;

    public const int Q_MIN_LENGTH = 2;

    public const int Q_MAX_LENGTH = 100;

    /**
     * @param  list<array{field: string, dir: 'asc'|'desc'}>  $sort
     * @param  array<string, string>  $filters
     */
    private function __construct(
        public int $pageNumber,
        public int $pageSize,
        public array $sort,
        public array $filters,
        public ?string $q,
    ) {}

    /**
     * @param  array<array-key, mixed>  $query  The raw query parameters, e.g. `$request->query()`.
     */
    public static function fromArray(array $query, ListQuerySpec $spec): self
    {
        $page = $query['page'] ?? [];
        if (! is_array($page)) {
            throw self::invalid('page', 'page must be an object such as page[number]=1.');
        }

        return new self(
            self::positiveInt($page['number'] ?? null, 'page[number]', 1, PHP_INT_MAX),
            self::positiveInt($page['size'] ?? null, 'page[size]', self::DEFAULT_PAGE_SIZE, self::MAX_PAGE_SIZE),
            self::sort($query, $spec),
            self::filters($query['filter'] ?? [], $spec),
            self::q($query),
        );
    }

    private static function positiveInt(mixed $value, string $parameter, int $default, int $max): int
    {
        if ($value === null) {
            return $default;
        }
        if (is_string($value) && preg_match('/^[0-9]{1,9}$/', $value) === 1) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < 1 || $value > $max) {
            $range = $max === PHP_INT_MAX ? 'a whole number of at least 1' : "a whole number from 1 to {$max}";

            throw self::invalid($parameter, "{$parameter} must be {$range}.");
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $query
     * @return list<array{field: string, dir: 'asc'|'desc'}>
     */
    private static function sort(array $query, ListQuerySpec $spec): array
    {
        if (! array_key_exists('sort', $query)) {
            return $spec->defaultSort === null ? [] : self::parseSort($spec->defaultSort, null);
        }
        if (! is_string($query['sort'])) {
            throw self::invalid('sort', 'sort must be a comma-separated list of fields.');
        }

        return self::parseSort($query['sort'], $spec->sortable);
    }

    /**
     * @param  list<string>|null  $allowed  Null skips the whitelist (the spec's own default sort).
     * @return list<array{field: string, dir: 'asc'|'desc'}>
     */
    private static function parseSort(string $sort, ?array $allowed): array
    {
        $result = [];
        foreach (explode(',', $sort) as $token) {
            $dir = str_starts_with($token, '-') ? 'desc' : 'asc';
            $field = $dir === 'desc' ? substr($token, 1) : $token;
            if ($field === '' || ($allowed !== null && ! in_array($field, $allowed, true))) {
                $choices = $allowed === null || $allowed === [] ? 'none' : implode(', ', $allowed);

                throw self::invalid('sort', "sort accepts only these fields: {$choices}.");
            }
            $result[] = ['field' => $field, 'dir' => $dir];
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private static function filters(mixed $filter, ListQuerySpec $spec): array
    {
        if (! is_array($filter)) {
            throw self::invalid('filter', 'filter must be an object such as filter[field]=value.');
        }

        $filters = [];
        foreach ($filter as $field => $value) {
            $parameter = "filter[{$field}]";
            if (! in_array((string) $field, $spec->filterable, true)) {
                throw self::invalid($parameter, "{$parameter} is not a supported filter.");
            }
            if (! is_string($value)) {
                throw self::invalid($parameter, "{$parameter} must be a single value.");
            }
            $filters[(string) $field] = $value;
        }

        return $filters;
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    private static function q(array $query): ?string
    {
        if (! array_key_exists('q', $query)) {
            return null;
        }
        $q = is_string($query['q']) ? trim($query['q']) : '';
        $length = mb_strlen($q, 'UTF-8');
        if ($length < self::Q_MIN_LENGTH || $length > self::Q_MAX_LENGTH) {
            throw self::invalid('q', 'q must be '.self::Q_MIN_LENGTH.' to '.self::Q_MAX_LENGTH.' characters long.');
        }

        return $q;
    }

    private static function invalid(string $parameter, string $message): InvalidQueryParameter
    {
        return new InvalidQueryParameter('INVALID_QUERY_PARAMETER', $message, ['parameter' => $parameter]);
    }
}
