<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

/** One exportable report (spec 11 §4). Rows are keyed by column; the pipeline picks, orders and guards the cells. */
interface ExportDefinition
{
    public function key(): string;

    /** @return list<string> Holding any one of these lets a user export the report. */
    public function permissions(): array;

    /**
     * Checks the parameters and fixes anything relative (a "today" range becomes dates), so a queued run sees
     * what the requester saw. Throws the API's 400 and 422 errors.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function normalize(array $params): array;

    /** @return list<string> Every column, in file order. */
    public function columns(): array;

    /** @return list<string> Used when the requester picks none; never a sensitive column. */
    public function defaultColumns(): array;

    /** @return list<string> Any one of these reveals the column; empty when the column is not sensitive. */
    public function revealPermissions(string $column): array;

    /** @param array<string, mixed> $params */
    public function count(array $params, ExportScope $scope): int;

    /**
     * @param  array<string, mixed>  $params
     * @param  list<string>  $columns  The chosen columns; sensitive ones are already authorised.
     * @param  callable(array<string, mixed>): void  $onRow
     */
    public function each(array $params, ExportScope $scope, array $columns, callable $onRow): void;
}
