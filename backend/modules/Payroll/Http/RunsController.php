<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payroll\Application\Runs\EntryEditor;
use Modules\Payroll\Application\Runs\PayRuns;
use Modules\Payroll\Application\Runs\RunComputer;
use Modules\Payroll\Application\Runs\RunList;
use Modules\Payroll\Application\Runs\RunWorkflow;
use Modules\Payroll\Http\Requests\ComputeRunRequest;
use Modules\Payroll\Http\Requests\CreateRunRequest;
use Modules\Payroll\Http\Requests\RejectRunRequest;
use Modules\Payroll\Http\Requests\UpdateEntryRequest;
use Modules\Payroll\Infrastructure\Persistence\EntryRecord;
use Modules\Payroll\Infrastructure\Persistence\RunRecord;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\Paginator;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Pay runs and their entries (spec 10 §3, §6; ADR 034 items 4–6, 14–15). */
final class RunsController
{
    use HandlesETags;
    use Responds;

    public function __construct(
        private readonly PayRuns $runs,
        private readonly RunList $list,
        private readonly PayrollPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $this->list->page(ListQuery::fromArray($query, RunList::spec()));
        /** @var list<RunRecord> $items */
        $items = $page->items;

        return $this->paged($request, $query, $page, $this->presenter->runs($items));
    }

    public function store(CreateRunRequest $request): JsonResponse
    {
        /** @var array{period_id: string, rule_set_id?: string|null, rule_set_override_reason?: string|null} $input */
        $input = $request->validated();
        $run = $this->runs->create($input);

        return self::one($this->presenter->run($run), 201, '/api/v1/payroll/runs/'.$run->ulid);
    }

    /** The run, with one page of entries (`page[…]`, `q`, `filter[status]`, `sort`) in `entries`. */
    public function show(Request $request, string $run): JsonResponse
    {
        $record = $this->runs->find($run);
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $this->list->entries($record, ListQuery::fromArray($query, RunList::entrySpec()));
        /** @var list<EntryRecord> $items */
        $items = $page->items;

        return self::one($this->presenter->run($record) + [
            'entries' => ['data' => array_map(fn (EntryRecord $e) => $this->presenter->entry($e), $items), 'meta' => $page->meta()],
        ]);
    }

    public function sync(string $run): JsonResponse
    {
        $record = $this->runs->find($run);
        $added = $this->runs->sync($record);

        return new JsonResponse(['data' => $this->presenter->run($this->runs->find($run)), 'meta' => ['added' => $added]], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function compute(ComputeRunRequest $request, RunComputer $computer, string $run): JsonResponse
    {
        /** @var list<string>|null $ids */
        $ids = $request->validated('entry_ids');
        $record = $computer->compute($this->runs->find($run), $ids);

        return self::one($this->presenter->run($record));
    }

    public function submit(RunWorkflow $workflow, string $run): JsonResponse
    {
        return self::one($this->presenter->run($workflow->submit($this->runs->find($run))));
    }

    public function approve(RunWorkflow $workflow, string $run): JsonResponse
    {
        return self::one($this->presenter->run($workflow->approve($this->runs->find($run))));
    }

    public function reject(RejectRunRequest $request, RunWorkflow $workflow, string $run): JsonResponse
    {
        return self::one($this->presenter->run($workflow->reject($this->runs->find($run), trim((string) $request->validated('reason')))));
    }

    public function release(RunWorkflow $workflow, string $run): JsonResponse
    {
        return self::one($this->presenter->run($workflow->release($this->runs->find($run))));
    }

    public function showEntry(string $run, string $entry): JsonResponse
    {
        return self::one($this->presenter->entryDetail($this->runs->findEntry($this->runs->find($run), $entry)));
    }

    public function updateEntry(UpdateEntryRequest $request, EntryEditor $editor, string $run, string $entry): JsonResponse
    {
        $runRecord = $this->runs->find($run);
        $record = $this->runs->findEntry($runRecord, $entry);
        $this->assertIfMatch($request, $this->etag($record->ulid, (int) $record->version));
        /** @var array<string, mixed> $input */
        $input = $request->validated();

        return self::one($this->presenter->entryDetail($editor->update($runRecord, $record, $input)));
    }

    /**
     * @param  array<array-key, mixed>  $query
     * @param  list<array<string, mixed>>  $data
     */
    private function paged(Request $request, array $query, Paginator $page, array $data): JsonResponse
    {
        $link = function (int $number) use ($request, $query, $page): string {
            $params = array_merge($query, ['page' => ['number' => $number, 'size' => $page->size]]);

            return '/'.$request->path().'?'.str_replace(['%5B', '%5D'], ['[', ']'], http_build_query($params));
        };

        return new JsonResponse([
            'data' => $data,
            'meta' => $page->meta(),
            'links' => [
                'next' => $page->number < $page->totalPages() ? $link($page->number + 1) : null,
                'prev' => $page->number > 1 ? $link(min($page->number - 1, max(1, $page->totalPages()))) : null,
            ],
        ], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
