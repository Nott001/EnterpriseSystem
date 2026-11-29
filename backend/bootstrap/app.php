<?php

declare(strict_types=1);

use App\Exceptions\ApiProblem;
use App\Exceptions\ProblemDetailsRenderer;
use App\Http\Middleware\AssignTraceId;
use App\Http\Middleware\EnforceIdempotency;
use App\Http\Middleware\EnsureJsonApi;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Shared\Domain\Exceptions\AppException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::prefix('api/v1')->middleware('api.v1')->group(base_path('routes/api.php'));

            if (app()->environment('testing')) {
                Route::prefix('api/v1/_test')->middleware('api.v1')->group(base_path('routes/testing.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Also global, so responses that never reach a route (404, 405) still get a trace ID and headers.
        $middleware->prepend([AssignTraceId::class, SecurityHeaders::class]);

        $middleware->group('api.v1', [
            AssignTraceId::class,
            SecurityHeaders::class,
            EnsureJsonApi::class,
            'throttle:api',
        ]);

        $middleware->alias([
            'permission' => RequirePermission::class,
            'idempotent' => EnforceIdempotency::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected failures are answered, not reported; everything else is logged with its trace ID.
        $exceptions->dontReport([AppException::class, ApiProblem::class]);

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof HttpResponseException) {
                return null;
            }

            return app(ProblemDetailsRenderer::class)->render($e, $request);
        });
    })->create();
