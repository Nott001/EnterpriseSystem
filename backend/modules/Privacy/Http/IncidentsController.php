<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Privacy\Application\Incidents\IncidentCommands;
use Modules\Privacy\Application\Incidents\IncidentPresenter;
use Modules\Privacy\Infrastructure\Incidents\IncidentStore;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Http\Concerns\HandlesETags;

/** The incident and breach register (spec 12 §2.1 item 6 and §4, ADR 037 items 21–23). */
final class IncidentsController
{
    use HandlesETags;

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function __construct(
        private readonly CurrentUser $current,
        private readonly IncidentStore $store,
        private readonly IncidentPresenter $presenter,
        private readonly IncidentCommands $commands,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $this->store->page(ListQuery::fromArray($query, new ListQuerySpec(['discovered_at', 'npc_deadline_at', 'severity'], ['status', 'is_personal_data_breach'], '-discovered_at')));

        return new JsonResponse(['data' => array_map($this->presenter->item(...), $page->items), 'meta' => $page->meta()], 200, ['Cache-Control' => 'no-store, private'], self::JSON);
    }

    public function store(IncidentRequest $request): JsonResponse
    {
        $ulid = $this->commands->record($request->validated(), $this->actor());

        return $this->detail($ulid, 201)->header('Location', '/api/v1/privacy/incidents/'.$ulid);
    }

    public function show(string $incident): JsonResponse
    {
        return $this->detail($incident);
    }

    public function update(IncidentRequest $request, string $incident): JsonResponse
    {
        $this->commands->update($incident, $request->validated(), $this->actor(), fn (\stdClass $row) => $this->assertIfMatch($request, $this->etag((string) $row->ulid, (int) $row->version)));

        return $this->detail($incident);
    }

    public function note(IncidentNoteRequest $request, string $incident): JsonResponse
    {
        $this->commands->note($incident, (string) $request->validated('note'), $this->actor());

        return $this->detail($incident, 201);
    }

    public function close(CloseIncidentRequest $request, string $incident): JsonResponse
    {
        $this->commands->close($incident, $request->validated(), $this->actor());

        return $this->detail($incident);
    }

    private function detail(string $ulid, int $status = 200): JsonResponse
    {
        $row = $this->store->find($ulid);
        $etag = $this->etag((string) $row->ulid, (int) $row->version);

        return new JsonResponse(['data' => $this->presenter->detail($row), 'meta' => ['etag' => $etag]], $status, ['ETag' => $etag, 'Cache-Control' => 'no-store, private'], self::JSON);
    }

    private function actor(): string
    {
        return ($this->current->identity() ?? throw new Unauthenticated)->ulid;
    }
}
