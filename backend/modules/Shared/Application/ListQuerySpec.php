<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

/** What a list endpoint allows: whitelisted sort and filter fields, and its default sort. */
final readonly class ListQuerySpec
{
    /**
     * @param  list<string>  $sortable  Fields a client may sort by.
     * @param  list<string>  $filterable  Fields a client may filter by (`filter[field]`).
     * @param  string|null  $defaultSort  Used when no `sort` is given, e.g. `-created_at`.
     */
    public function __construct(
        public array $sortable,
        public array $filterable,
        public ?string $defaultSort = null,
    ) {}
}
