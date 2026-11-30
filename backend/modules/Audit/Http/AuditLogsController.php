<?php

declare(strict_types=1);

namespace Modules\Audit\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Audit\Application\AuditLogEntry;
use Modules\Audit\Application\AuditLogFilter;
use Modules\Audit\Application\ExportAuditLogs;
use Modules\Audit\Application\SearchAuditLogs;
use Modules\Audit\Application\VerifyAuditLogRange;
use Modules\Audit\Contracts\ActorDirectory;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\ListQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The read-only Audit Log viewer (spec 06 §4, LOG-03). */
final readonly class AuditLogsController
{
    public function index(Request $request, SearchAuditLogs $search): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $search->page(ListQuery::fromArray($query, SearchAuditLogs::spec()));
        $link = function (int $number) use ($request, $query, $page): string {
            $params = array_merge($query, ['page' => ['number' => $number, 'size' => $page->size]]);

            return '/'.$request->path().'?'.str_replace(['%5B', '%5D'], ['[', ']'], http_build_query($params));
        };

        return new JsonResponse([
            'data' => array_map(fn (AuditLogEntry $e): array => AuditLogPresenter::item($e), $page->items),
            'meta' => $page->meta(),
            'links' => [
                'next' => $page->number < $page->totalPages() ? $link($page->number + 1) : null,
                'prev' => $page->number > 1 ? $link(min($page->number - 1, max(1, $page->totalPages()))) : null,
            ],
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function show(string $id, SearchAuditLogs $search): JsonResponse
    {
        $entry = $search->find($id) ?? throw new NotFound('NOT_FOUND', 'This audit log entry does not exist.');

        return new JsonResponse(['data' => AuditLogPresenter::detail($entry)], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function verify(VerifyAuditLogsRequest $request, VerifyAuditLogRange $verify): JsonResponse
    {
        $result = $verify(...$request->range());

        return new JsonResponse(['data' => [
            'valid' => $result->ok,
            'checked' => $result->rowsChecked,
            'first_invalid_id' => $result->brokenAtUlid,
        ]]);
    }

    public function export(ExportAuditLogsRequest $request, ExportAuditLogs $export, ActorDirectory $actors): StreamedResponse
    {
        $file = $export(AuditLogFilter::fromInput($request->validated(), $actors));
        $write = $file['write'];

        return new StreamedResponse(function () use ($write): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                throw new \RuntimeException('Cannot open the output stream.');
            }
            $write($out);
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
