<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Everything one module holds about a subject, as JSON for the bundle and rows for the CSVs. */
final readonly class PersonalDataSet
{
    /**
     * @param  array<string, mixed>  $json
     * @param  array<string, list<array<string, string|int|null>>>  $datasets
     */
    public function __construct(
        public array $json = [],
        public array $datasets = [],
    ) {}
}
