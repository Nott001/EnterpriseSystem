<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Http\JsonResponse;
use Modules\Privacy\Application\Retention\DryRun;

/** POST /privacy/retention/dry-run (spec 12 §4). */
final class RetentionDryRunController
{
    public function __invoke(DryRun $dryRun): JsonResponse
    {
        return new JsonResponse(
            ['data' => $dryRun->handle()->toArray()],
            200,
            ['Cache-Control' => 'no-store, private'],
        );
    }
}
