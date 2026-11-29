<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/** Health endpoints (02 §8). */
final class HealthController
{
    /** Public liveness: status and release version only. */
    public function show(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok', 'version' => (string) config('app.version')]);
    }
}
