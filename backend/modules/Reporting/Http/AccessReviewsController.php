<?php

declare(strict_types=1);

namespace Modules\Reporting\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Reporting\Application\AccessReviews\AccessReviews;
use Modules\Reporting\Domain\AccessReview;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Http\Concerns\HandlesETags;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** /reports/access-reviews (spec 11 §3.4, §6; audit.read). PATCH and sign-off take If-Match. */
final class AccessReviewsController
{
    use HandlesETags;
    use Responds;

    public function __construct(private readonly AccessReviews $reviews, private readonly CurrentUser $user) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $raw */
        $raw = $request->query();
        $q = ListQuery::fromArray($raw, new ListQuerySpec([], []));
        $result = $this->reviews->list($q->pageNumber, $q->pageSize);

        return self::json(['data' => $result['rows'], 'meta' => [
            'page' => ['number' => $q->pageNumber, 'size' => $q->pageSize, 'total' => $result['total'],
                'total_pages' => $result['total'] === 0 ? 0 : intdiv($result['total'] - 1, $q->pageSize) + 1],
            'due' => $result['due'],
        ]]);
    }

    public function store(): JsonResponse
    {
        $ulid = $this->reviews->start($this->userUlid());

        return $this->respond($ulid, 201);
    }

    public function show(string $review): JsonResponse
    {
        return $this->respond($review);
    }

    public function update(Request $request, string $review): JsonResponse
    {
        $version = $this->reviews->versionOf($review);
        $this->assertIfMatch($request, $this->etag($review, $version));
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.AccessReview::MAX_DECISIONS_PER_CALL],
            'items.*.user_id' => ['required', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/', 'distinct'],
            'items.*.decision' => ['required', 'string', 'in:'.implode(',', AccessReview::DECISIONS)],
            'items.*.comment' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var list<array{user_id: string, decision: string, comment?: ?string}> $items */
        $items = $data['items'];
        $this->reviews->decide($review, $version, array_map(fn (array $i) => ['user_id' => $i['user_id'], 'decision' => $i['decision'], 'comment' => $i['comment'] ?? null], $items), $this->userUlid());

        return $this->respond($review);
    }

    public function signOff(Request $request, string $review): JsonResponse
    {
        $version = $this->reviews->versionOf($review);
        $this->assertIfMatch($request, $this->etag($review, $version));
        $this->reviews->signOff($review, $version, $this->userUlid());

        return $this->respond($review);
    }

    private function respond(string $ulid, int $status = 200): JsonResponse
    {
        $shown = $this->reviews->show($ulid);

        return self::json(['data' => $shown['review'] + ['items' => $shown['items']]], $status, ['ETag' => $this->etag($ulid, $shown['review']['version'])]);
    }

    private function userUlid(): string
    {
        return ($this->user->identity() ?? throw new AccessDeniedHttpException)->ulid;
    }
}
