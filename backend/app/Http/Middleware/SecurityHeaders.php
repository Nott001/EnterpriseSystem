<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Security headers for API responses (VAL-03, VAL-04); nginx sends the same set for static files. */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        foreach (self::headers() as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /**
     * @return array<string, string>
     */
    public static function headers(): array
    {
        $mediaCdn = (string) config('app.media_cdn');

        return [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; "
                ."img-src 'self' data: https://{$mediaCdn}; object-src 'none'; base-uri 'none'; "
                ."frame-ancestors 'none'; form-action 'self'; require-trusted-types-for 'script'",
            'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
    }
}
