<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiProblem;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * JSON only (02 §1): unsafe requests with a body must be `application/json` (415 otherwise) and parse as a
 * JSON object or array (400 MALFORMED_JSON otherwise). JSON responses say `charset=utf-8`. Upload routes
 * listed in config `api.upload_routes` ("METHOD uri") take `multipart/form-data` instead (02 §2, VAL-05).
 */
final class EnsureJsonApi
{
    private const BODY_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getMethod(), self::BODY_METHODS, true) && self::hasBody($request)) {
            if (self::isUploadRoute($request)) {
                if (! self::hasMediaType($request, 'multipart/form-data')) {
                    throw ApiProblem::unsupportedMediaType();
                }
            } else {
                if (! self::hasMediaType($request, 'application/json')) {
                    throw ApiProblem::unsupportedMediaType();
                }
                self::assertWellFormed($request->getContent());
            }
        }

        /** @var Response $response */
        $response = $next($request);

        if (strtolower(trim((string) $response->headers->get('Content-Type'))) === 'application/json') {
            $response->headers->set('Content-Type', 'application/json; charset=utf-8');
        }

        return $response;
    }

    private static function hasBody(Request $request): bool
    {
        return $request->getContent() !== '' || $request->request->count() > 0 || $request->files->count() > 0;
    }

    private static function hasMediaType(Request $request, string $expected): bool
    {
        $mediaType = explode(';', (string) $request->headers->get('Content-Type'), 2)[0];

        return strtolower(trim($mediaType)) === $expected;
    }

    private static function isUploadRoute(Request $request): bool
    {
        $route = $request->route();
        if (! $route instanceof Route) {
            return false;
        }
        /** @var list<string> $uploads */
        $uploads = config('api.upload_routes', []);

        return in_array($request->getMethod().' '.ltrim($route->uri(), '/'), $uploads, true);
    }

    private static function assertWellFormed(string $content): void
    {
        if ($content === '') {
            return;
        }

        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ApiProblem::malformedJson();
        }

        if (! is_array($decoded)) {
            throw ApiProblem::malformedJson('The request body must be a JSON object or array.');
        }
    }
}
