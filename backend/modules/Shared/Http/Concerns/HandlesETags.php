<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Concerns;

use Illuminate\Http\Request;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\Exceptions\PreconditionRequired;

/**
 * Optimistic concurrency for editable resources (02 §5). A controller returns `etag($ulid, $version)` on GET
 * and calls `assertIfMatch()` before PATCH/PUT/DELETE. Strong comparison only: weak tags and `*` never match.
 */
trait HandlesETags
{
    protected function etag(string $ulid, int $version): string
    {
        return '"'.substr(hash('sha256', $ulid.':'.$version), 0, 32).'"';
    }

    protected function assertIfMatch(Request $request, string $currentEtag): void
    {
        $header = trim((string) $request->headers->get('If-Match'));
        if ($header === '') {
            throw new PreconditionRequired('IF_MATCH_REQUIRED', 'Send the If-Match header with the ETag you last read.');
        }

        foreach (explode(',', $header) as $tag) {
            if (hash_equals($currentEtag, trim($tag))) {
                return;
            }
        }

        throw new PreconditionFailed('ETAG_MISMATCH');
    }
}
