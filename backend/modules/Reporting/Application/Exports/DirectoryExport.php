<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Modules\Employees\Contracts\EmployeeExportRows;

/** `employees.directory`: the Spec 07 employee export, now through the pipeline (ADR 035 item 15; reports.employees). */
final readonly class DirectoryExport implements ExportDefinition
{
    use FilterParams;

    public function __construct(private EmployeeExportRows $rows) {}

    public function key(): string
    {
        return 'employees.directory';
    }

    public function permissions(): array
    {
        return ['reports.employees'];
    }

    public function normalize(array $params): array
    {
        return ['filter' => self::filter($params)];
    }

    public function columns(): array
    {
        return $this->rows->columns();
    }

    public function defaultColumns(): array
    {
        return $this->rows->defaultColumns();
    }

    public function revealPermissions(string $column): array
    {
        return $this->rows->revealPermissions($column);
    }

    public function count(array $params, ExportScope $scope): int
    {
        return $this->rows->count(self::filter($params), $this->mayFindByGovernmentId($scope));
    }

    public function each(array $params, ExportScope $scope, array $columns, callable $onRow): void
    {
        foreach ($this->rows->rows(self::filter($params), $columns, $this->mayFindByGovernmentId($scope)) as $cells) {
            $onRow(array_combine($columns, $cells));
        }
    }

    /** Filtering by government ID needs the permission that reveals one (spec 07). */
    private function mayFindByGovernmentId(ExportScope $scope): bool
    {
        return $scope->holdsAny([...$this->rows->revealPermissions('sss'), ...$this->rows->revealPermissions('tin')]);
    }
}
