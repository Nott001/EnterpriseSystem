<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Http\JsonResponse;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Privacy\Application\Retention\ListRules;
use Modules\Privacy\Application\Retention\UpdateRules;
use Modules\Privacy\Domain\RetentionRule;
use Modules\Shared\Application\Exceptions\Unauthenticated;

/** GET/PUT /privacy/retention-rules (ADR 036 items 13–15). */
final class RetentionRulesController
{
    public function __construct(private readonly CurrentUser $current) {}

    public function index(ListRules $rules): JsonResponse
    {
        return self::response($rules->all());
    }

    public function update(UpdateRetentionRulesRequest $request, UpdateRules $update): JsonResponse
    {
        /** @var list<array{category: string, retain_days: int, basis_note: string}> $rules */
        $rules = $request->validated('rules');

        return self::response($update->handle(
            $rules,
            (string) $request->validated('reason'),
            ($this->current->identity() ?? throw new Unauthenticated)->ulid,
        ));
    }

    /** @param  list<RetentionRule>  $rules */
    private static function response(array $rules): JsonResponse
    {
        $data = array_map(static fn (RetentionRule $rule): array => [
            'category' => $rule->category,
            'retain_days' => $rule->retainDays,
            'action' => $rule->action,
            'basis_note' => $rule->basisNote,
            'version' => $rule->version,
            'floor_days' => RetentionRule::floor($rule->category),
        ], $rules);

        return new JsonResponse(['data' => $data], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
