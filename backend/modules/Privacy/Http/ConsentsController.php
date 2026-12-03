<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Privacy\Application\Acknowledgments\AcknowledgmentReport;
use Modules\Privacy\Application\Consents\ConsentList;
use Modules\Privacy\Application\Consents\WithdrawConsent;
use Modules\Privacy\Infrastructure\DatabaseConsentRegistry;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;

/** Consents and notice acknowledgments (spec 12 §2.1 items 4 and 5, ADR 037 items 19 and 20). */
final class ConsentsController
{
    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function index(Request $request, ConsentList $consents): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $consents->page(ListQuery::fromArray($query, new ListQuerySpec([], ['employee_id', 'purpose'])));

        return new JsonResponse(['data' => $page->items, 'meta' => $page->meta()], 200, ['Cache-Control' => 'no-store, private'], self::JSON);
    }

    public function withdraw(WithdrawConsent $withdraw, string $employee, string $purpose): JsonResponse
    {
        // The purpose is checked after the permission, so an unknown one is a plain 404.
        if (! in_array($purpose, DatabaseConsentRegistry::PURPOSES, true)) {
            throw new NotFound;
        }

        return new JsonResponse(['data' => $withdraw->handle($employee, $purpose)], 200, ['Cache-Control' => 'no-store, private'], self::JSON);
    }

    public function acknowledgments(Request $request, AcknowledgmentReport $report): JsonResponse
    {
        $filter = $request->query('filter');
        $version = is_array($filter) ? ($filter['notice_version'] ?? null) : null;
        if (! is_string($version) || ! ctype_digit($version) || (int) $version < 1) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[notice_version] must be a notice version number.', ['parameter' => 'filter[notice_version]']);
        }

        return new JsonResponse(['data' => $report->forVersion((int) $version)], 200, ['Cache-Control' => 'no-store, private'], self::JSON);
    }
}
