<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Reporting\Application\Exports\ExportRegistry;
use Modules\Reporting\Application\Exports\Exports;
use Modules\Reporting\Application\Exports\RequestExport;
use Modules\Reporting\Application\Exports\RunBundle;
use Modules\Reporting\Application\Exports\RunExport;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /reports/exports (spec 11 §4 and §6, ADR 035 items 12–16). Every read is the owner's only; anything else is 404.
 */
final class ExportsController
{
    use Responds;

    public function __construct(
        private readonly Exports $exports,
        private readonly ExportRegistry $registry,
        private readonly CurrentUser $user,
        private readonly AuditLogger $audit,
        private readonly RunBundle $bundles,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $raw */
        $raw = $request->query();
        $q = ListQuery::fromArray($raw, new ListQuerySpec([], []));
        $result = $this->exports->mine($this->me(), $q->pageNumber, $q->pageSize);

        return self::json(['data' => $result['rows'], 'meta' => ['page' => [
            'number' => $q->pageNumber, 'size' => $q->pageSize, 'total' => $result['total'],
            'total_pages' => $result['total'] === 0 ? 0 : intdiv($result['total'] - 1, $q->pageSize) + 1,
        ]]]);
    }

    public function store(RequestExportRequest $request, RequestExport $requestExport): JsonResponse
    {
        /** @var array{report: string, format: string, reason: string, params?: array<string, mixed>, columns?: list<string>} $data */
        $data = $request->validated();
        $ulid = $requestExport($data['report'], $data['params'] ?? [], $data['format'], $data['reason'], $data['columns'] ?? []);
        $export = Exports::present($this->exports->record($ulid, $this->me()));

        // A CSV is queued (202) even when a sync queue has already run it; a print export exists at once (201).
        return self::json(['data' => $export], $data['format'] === 'pdf' ? 201 : 202);
    }

    public function show(string $export): JsonResponse
    {
        return self::json(['data' => Exports::present($this->exports->record($export, $this->me()))]);
    }

    public function download(string $export): StreamedResponse
    {
        $row = $this->exports->record($export, $this->me());
        $this->assertStillAllowed($row);
        if ($row->status !== 'ready' || $row->file_key === null || ! Storage::disk(RunExport::DISK)->exists((string) $row->file_key)) {
            throw self::notFound();
        }
        $this->audit->record('report.export_downloaded', new AuditSubject('report_export', $export), [], ['report' => $row->report, 'row_count' => (int) $row->row_count]);
        $stream = Storage::disk(RunExport::DISK)->readStream((string) $row->file_key);
        $zip = $row->format === 'zip';
        $name = str_replace('.', '-', (string) $row->report).'-'.(new \DateTimeImmutable((string) $row->created_at, new \DateTimeZone('UTC')))->format('Ymd\THis\Z').($zip ? '.zip' : '.csv');

        return new StreamedResponse(function () use ($stream): void {
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $zip ? 'application/zip' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The rows of a print ("pdf") export for the print view, with the watermark facts (ADR 035 item 14).
     */
    public function rows(string $export): JsonResponse
    {
        $row = $this->exports->record($export, $this->me());
        if ($row->format !== 'pdf' || $row->status !== 'ready') {
            throw self::notFound();
        }
        $this->assertStillAllowed($row);
        ['params' => $params, 'scope' => $scope, 'columns' => $columns] = Exports::stored($row);
        $definition = $this->registry->get((string) $row->report) ?? throw self::notFound();
        $rows = [];
        $definition->each($params, $scope, $columns, function (array $r) use (&$rows, $columns): void {
            $rows[] = array_map(fn (string $c) => RunExport::cell($r[$c] ?? null), $columns);
        });

        return self::json(['data' => [
            'report' => (string) $row->report, 'columns' => $columns, 'rows' => $rows,
            'exported_by' => $scope->displayName, 'exported_at' => Exports::iso($row->created_at),
        ]]);
    }

    /**
     * A file or print view is served only while its owner still holds the report's permission and the extra
     * permission of every sensitive column in it: losing a role ends access at once, not after 24 hours.
     */
    private function assertStillAllowed(\stdClass $row): void
    {
        $identity = $this->user->identity() ?? throw new Unauthenticated;
        if ($row->format === 'zip') {
            $source = $this->bundles->source((string) $row->report) ?? throw self::notFound();
            if (array_intersect($source->permissions(), array_values($identity->permissions)) === []) {
                throw new Forbidden;
            }

            return;
        }
        $definition = $this->registry->get((string) $row->report) ?? throw self::notFound();
        $held = array_values($identity->permissions);
        $allowed = array_intersect($definition->permissions(), $held) !== [];
        foreach (Exports::stored($row)['columns'] as $column) {
            $needs = $definition->revealPermissions($column);
            $allowed = $allowed && ($needs === [] || array_intersect($needs, $held) !== []);
        }
        if (! $allowed) {
            throw new Forbidden;
        }
    }

    private function me(): string
    {
        return ($this->user->identity() ?? throw new Unauthenticated)->ulid;
    }

    private static function notFound(): NotFound
    {
        return new NotFound('EXPORT_NOT_FOUND', 'No export of yours has this ID, or it has expired.');
    }
}
