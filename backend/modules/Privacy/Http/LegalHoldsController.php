<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Privacy\Application\LegalHolds\ListHolds;
use Modules\Privacy\Application\LegalHolds\PlaceHold;
use Modules\Privacy\Application\LegalHolds\ReleaseHold;
use Modules\Privacy\Domain\LegalHold;
use Modules\Shared\Application\Exceptions\Unauthenticated;

/** GET/POST /privacy/legal-holds and POST /privacy/legal-holds/{id}/release (ADR 036 item 16). */
final class LegalHoldsController
{
    public function __construct(private readonly CurrentUser $current) {}

    public function index(ListHolds $holds): JsonResponse
    {
        return new JsonResponse(
            ['data' => array_map(self::present(...), $holds->all())],
            200,
            ['Cache-Control' => 'no-store, private'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    public function store(PlaceHoldRequest $request, PlaceHold $place): JsonResponse
    {
        $hold = $place->handle(
            (string) $request->validated('subject_type'),
            (string) $request->validated('subject_ulid'),
            (string) $request->validated('reason'),
            ($this->current->identity() ?? throw new Unauthenticated)->ulid,
        );

        return new JsonResponse(['data' => self::present($hold)], 201, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function release(ReleaseHoldRequest $request, ReleaseHold $release, string $hold): JsonResponse
    {
        $released = $release->handle(
            $hold,
            (string) $request->validated('reason'),
            ($this->current->identity() ?? throw new Unauthenticated)->ulid,
        );

        return new JsonResponse(['data' => self::present($released)], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<string, mixed> */
    private static function present(LegalHold $hold): array
    {
        $time = static fn (\DateTimeImmutable $at): string => $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');

        return [
            'id' => $hold->ulid,
            'subject_type' => $hold->subjectType,
            'subject_ulid' => $hold->subjectUlid,
            'reason' => $hold->reason,
            'placed_by' => $hold->placedBy,
            'placed_at' => $time($hold->placedAt),
            'released_by' => $hold->releasedBy,
            'released_at' => $hold->releasedAt === null ? null : $time($hold->releasedAt),
            'active' => $hold->active(),
        ];
    }
}
