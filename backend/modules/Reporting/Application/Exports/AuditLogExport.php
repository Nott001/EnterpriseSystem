<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Modules\Audit\Contracts\AuditTrailExport;

/** `audit.logs`: the Spec 06 audit log export, now through the pipeline (ADR 035 item 15; audit.read). */
final readonly class AuditLogExport implements ExportDefinition
{
    use FilterParams;

    public function __construct(private AuditTrailExport $trail) {}

    public function key(): string
    {
        return 'audit.logs';
    }

    public function permissions(): array
    {
        return ['audit.read'];
    }

    public function normalize(array $params): array
    {
        $filter = self::filter($params);
        $this->trail->count($filter); // validates the filters

        return ['filter' => $filter];
    }

    public function columns(): array
    {
        return $this->trail->columns();
    }

    public function defaultColumns(): array
    {
        return $this->trail->columns();
    }

    public function revealPermissions(string $column): array
    {
        return [];
    }

    public function count(array $params, ExportScope $scope): int
    {
        return $this->trail->count(self::filter($params));
    }

    public function each(array $params, ExportScope $scope, array $columns, callable $onRow): void
    {
        $all = $this->trail->columns();
        $this->trail->each(self::filter($params), fn (array $cells) => $onRow(array_combine($all, $cells)));
    }
}
