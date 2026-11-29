<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\ApiProblem;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Application\Exceptions\NotFound;

/** Health endpoints (02 §8). */
final class HealthController
{
    private const LOCAL_IPS = ['127.0.0.1', '::1'];

    /** Public liveness: status and release version only. */
    public function show(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok', 'version' => (string) config('app.version')]);
    }

    /**
     * Readiness: DB, storage and queue. Localhost and the monitoring IPs only; everyone else gets 404.
     * Failures name the check, never the underlying error (that goes to the log).
     */
    public function ready(Request $request, ConnectionInterface $db, FilesystemFactory $files): JsonResponse
    {
        /** @var list<string> $monitors */
        $monitors = (array) config('health.monitor_ips', []);
        if (! in_array($request->ip(), [...self::LOCAL_IPS, ...$monitors], true)) {
            throw new NotFound;
        }

        $checks = [
            'db' => fn () => $db->select('select 1'),
            'storage' => fn () => $files->disk((string) config('health.storage_disk'))->exists((string) config('health.storage_probe')),
            'queue' => fn () => $db->table('jobs')->limit(1)->exists(),
        ];

        $results = [];
        $failed = [];
        foreach ($checks as $name => $check) {
            try {
                $check();
                $results[$name] = 'ok';
            } catch (\Throwable $e) {
                $failed[] = $name;
                Log::warning('Readiness check failed.', ['check' => $name, 'exception' => $e]);
            }
        }

        if ($failed !== []) {
            throw ApiProblem::notReady($failed);
        }

        return new JsonResponse(['status' => 'ok', 'checks' => $results]);
    }
}
