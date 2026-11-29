<?php

declare(strict_types=1);

namespace App\Http\Controllers\Testing;

use App\Http\Requests\Testing\StrictSampleRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Testing-only endpoints (routes/testing.php, loaded only in the testing environment). */
final class PlatformTestController
{
    use HandlesETags;

    public const COUNTER_KEY = 'test:idempotent:count';

    public const ETAG_ULID = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';

    private const ETAG_VERSION_KEY = 'test:etag:version';

    public function strict(StrictSampleRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $request->validated()]);
    }

    public function domainError(): never
    {
        throw new DomainRuleViolation('SAMPLE_RULE', 'Sample rule broken.');
    }

    public function boom(): never
    {
        throw new \RuntimeException('secret internals');
    }

    /**
     * Counts executions. Body flags: `fail` → 500 after counting, `reject` → 422 after counting.
     * `testing.idempotent_hold_ms` (set by test:fire-idempotent) keeps the request running to widen races.
     */
    public function idempotent(Request $request): JsonResponse
    {
        Cache::add(self::COUNTER_KEY, 0);
        $count = (int) Cache::increment(self::COUNTER_KEY);

        $holdMs = (int) config('testing.idempotent_hold_ms', 0);
        if ($holdMs > 0) {
            usleep($holdMs * 1000);
        }

        if ($request->boolean('fail')) {
            throw new \RuntimeException('handler failed');
        }
        if ($request->boolean('reject')) {
            throw new DomainRuleViolation('SAMPLE_RULE', 'Sample rule broken.');
        }

        return new JsonResponse(['count' => $count], 201);
    }

    public function showEtag(): JsonResponse
    {
        return $this->etagResponse($this->etagVersion());
    }

    public function updateEtag(Request $request): JsonResponse
    {
        $version = $this->etagVersion();
        $this->assertIfMatch($request, $this->etag(self::ETAG_ULID, $version));
        Cache::forever(self::ETAG_VERSION_KEY, $version + 1);

        return $this->etagResponse($version + 1);
    }

    private function etagVersion(): int
    {
        return (int) Cache::get(self::ETAG_VERSION_KEY, 1);
    }

    private function etagResponse(int $version): JsonResponse
    {
        $etag = $this->etag(self::ETAG_ULID, $version);

        return new JsonResponse(
            ['data' => ['id' => self::ETAG_ULID, 'version' => $version], 'meta' => ['etag' => $etag]],
            200,
            ['ETag' => $etag],
        );
    }
}
