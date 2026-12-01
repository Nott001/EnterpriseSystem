<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Audit\Contracts\SubjectHistoryEntry;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Application\Employees\EmployeeList;
use Modules\Employees\Application\Employees\EmployeeRegistry;
use Modules\Employees\Application\Export\ExportEmployees;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRepository;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Http\Concerns\HandlesETags;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Employee records (spec 07 §5). ETag is derived from ulid and version (02 §5). */
final class EmployeesController
{
    use HandlesETags;

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeePresenter $presenter,
        private readonly CurrentUser $current,
    ) {}

    public function index(Request $request, EmployeeList $list): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        unset($query['fields']); // AC-04: a client cannot choose a wider field set.
        $mayFindByGovernmentId = array_intersect(['sss', 'tin'], $this->presenter->revealable()) !== [];
        $page = $list->page(ListQuery::fromArray($query, EmployeeList::spec()), $mayFindByGovernmentId);
        $link = function (int $number) use ($request, $query, $page): string {
            $params = array_merge($query, ['page' => ['number' => $number, 'size' => $page->size]]);

            return '/'.$request->path().'?'.str_replace(['%5B', '%5D'], ['[', ']'], http_build_query($params));
        };

        /** @var list<EmployeeRecord> $items */
        $items = $page->items;

        return new JsonResponse([
            'data' => $this->presenter->listItems($items),
            'meta' => $page->meta(),
            'links' => [
                'next' => $page->number < $page->totalPages() ? $link($page->number + 1) : null,
                'prev' => $page->number > 1 ? $link(min($page->number - 1, max(1, $page->totalPages()))) : null,
            ],
        ], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function export(ExportEmployeesRequest $request, ExportEmployees $export): StreamedResponse
    {
        /** @var array<string, string> $filters */
        $filters = $request->validated('filter', []);
        /** @var list<string> $columns */
        $columns = $request->validated('columns', []);
        $file = $export($filters, $columns, trim((string) $request->validated('reason')), $this->presenter->revealable());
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
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** The employee's audit history, newest first (spec 07 §4), with SPI already redacted by the Audit module. */
    public function timeline(AuditTrailQuery $trail, string $employee): JsonResponse
    {
        $record = $this->find($employee);
        $entries = array_map(fn (SubjectHistoryEntry $e): array => [
            'action' => $e->action,
            'outcome' => $e->outcome,
            'occurred_at' => $e->occurredAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            'actor_name' => $e->actorName,
            'changes' => $e->changes,
            'reason' => $e->reason,
        ], $trail->forSubject(EmployeeFields::SUBJECT, $record->ulid, 50));

        return new JsonResponse(['data' => $entries], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function store(RegisterEmployeeRequest $request, EmployeeRegistry $registry): JsonResponse
    {
        $employee = $registry->register($request->validated(), $this->actorUlid());
        $response = $this->employeeResponse($employee, 201);
        $response->headers->set('Location', '/api/v1/employees/'.$employee->ulid);

        return $response;
    }

    public function show(string $employee): JsonResponse
    {
        return $this->employeeResponse($this->find($employee));
    }

    public function update(UpdateEmployeeRequest $request, EmployeeRegistry $registry, string $employee): JsonResponse
    {
        $record = $this->find($employee);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));

        return $this->employeeResponse($registry->update($record, $record->version, $request->validated()));
    }

    public function reveal(RevealRequest $request, EmployeeRegistry $registry, string $employee): JsonResponse
    {
        /** @var list<string> $fields */
        $fields = $request->validated('fields');
        $values = $registry->reveal($this->find($employee), $fields, $this->presenter->revealable());

        return new JsonResponse(['data' => (object) $values], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function archive(ArchiveRequest $request, EmployeeRegistry $registry, string $employee): JsonResponse
    {
        $record = $registry->archive($this->find($employee), (string) $request->validated('date_separated'), trim((string) $request->validated('reason')));

        return $this->employeeResponse($record);
    }

    public function reinstate(ReinstateRequest $request, EmployeeRegistry $registry, string $employee): JsonResponse
    {
        return $this->employeeResponse($registry->reinstate($this->find($employee), trim((string) $request->validated('reason'))));
    }

    private function find(string $ulid): EmployeeRecord
    {
        return $this->employees->findByUlid($ulid) ?? throw new NotFound;
    }

    private function actorUlid(): string
    {
        return ($this->current->identity() ?? throw new Unauthenticated)->ulid;
    }

    private function employeeResponse(EmployeeRecord $employee, int $status = 200): JsonResponse
    {
        $etag = $this->etag($employee->ulid, $employee->version);

        return new JsonResponse(
            ['data' => $this->presenter->detail($employee), 'meta' => ['etag' => $etag]],
            $status,
            ['ETag' => $etag, 'Cache-Control' => 'no-store, private'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
