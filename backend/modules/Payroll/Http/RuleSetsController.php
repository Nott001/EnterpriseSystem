<?php

declare(strict_types=1);

namespace Modules\Payroll\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Payroll\Application\RuleSets\RuleSets;
use Modules\Payroll\Http\Requests\ActivateRuleSetRequest;
use Modules\Payroll\Http\Requests\RuleSetRequest;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Rule sets (spec 10 §6, ADR 034 items 12–13). A short reference list, returned whole. */
final class RuleSetsController
{
    use HandlesETags;
    use Responds;

    public function __construct(private readonly RuleSets $ruleSets, private readonly PayrollPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->query('filter');
        $status = is_array($filter) && isset($filter['status']) && is_string($filter['status']) ? $filter['status'] : null;
        if ($status !== null && ! in_array($status, [RuleSets::DRAFT, RuleSets::ACTIVE, RuleSets::RETIRED], true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[status] must be draft, active or retired.', ['parameter' => 'filter[status]']);
        }

        return self::many($this->presenter->ruleSets($this->ruleSets->all($status)));
    }

    public function store(RuleSetRequest $request): JsonResponse
    {
        /** @var array{from_id?: string, code?: string, name?: string, definition?: array<string, mixed>} $input */
        $input = $request->validated();
        $record = $this->ruleSets->createDraft($input);

        return self::one($this->presenter->ruleSet($record, false), 201, '/api/v1/payroll/rule-sets/'.$record->ulid);
    }

    public function show(string $ruleSet): JsonResponse
    {
        return self::one($this->present($this->ruleSets->find($ruleSet)));
    }

    public function update(RuleSetRequest $request, string $ruleSet): JsonResponse
    {
        $record = $this->ruleSets->find($ruleSet);
        $this->assertIfMatch($request, $this->etag($record->ulid, (int) $record->row_version));
        /** @var array{name?: string, definition?: array<string, mixed>} $input */
        $input = $request->validated();

        return self::one($this->present($this->ruleSets->update($record, $input)));
    }

    public function activate(ActivateRuleSetRequest $request, string $ruleSet): JsonResponse
    {
        $record = $this->ruleSets->find($ruleSet);
        if ($request->headers->has('If-Match')) {
            $this->assertIfMatch($request, $this->etag($record->ulid, (int) $record->row_version));
        }

        return self::one($this->present($this->ruleSets->activate($record, (string) $request->validated('effective_from'))));
    }

    /** @return array<string, mixed> */
    private function present(RuleSetRecord $record): array
    {
        return $this->presenter->ruleSet($record, DB::table('pay_runs')->where('rule_set_id', $record->id)->exists());
    }
}
