<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use Symfony\Component\Yaml\Yaml;

/** Compares /api/v1 routes with the paths in docs/openapi.yaml (02 §9). Testing-only /_test routes are ignored. */
final class ApiDriftCheck extends Command
{
    protected $signature = 'api:drift {--spec= : Path to the OpenAPI document (default docs/openapi.yaml)}';

    protected $description = 'Fail when API routes and the OpenAPI document disagree.';

    private const PREFIX = 'api/v1';

    private const HTTP_METHODS = ['get', 'put', 'post', 'delete', 'patch', 'options'];

    public function handle(Router $router): int
    {
        $specPath = (string) ($this->option('spec') ?: base_path('../docs/openapi.yaml'));
        if (! is_file($specPath)) {
            $this->error("Cannot read {$specPath}.");

            return self::FAILURE;
        }

        $routes = $this->routePairs($router);
        $documented = $this->specPairs((array) Yaml::parseFile($specPath));

        $missingFromSpec = array_values(array_diff($routes, $documented));
        $missingFromRoutes = array_values(array_diff($documented, $routes));

        foreach ($missingFromSpec as $pair) {
            $this->line("Missing from the OpenAPI document: {$pair}");
        }
        foreach ($missingFromRoutes as $pair) {
            $this->line("Missing from the routes: {$pair}");
        }

        $documentedGuards = $this->specGuards((array) Yaml::parseFile($specPath));
        $mismatches = [];
        foreach ($this->routeGuards($router) as $pair => $guard) {
            $doc = $documentedGuards[$pair] ?? null;
            if ($doc !== null && $doc !== $guard) {
                $mismatches[] = $pair;
                $this->line("Permission mismatch: {$pair} guards \"{$guard}\", documents \"{$doc}\"");
            }
        }

        if ($missingFromSpec !== [] || $missingFromRoutes !== [] || $mismatches !== []) {
            $this->error('API drift found.');

            return self::FAILURE;
        }

        $this->info('No drift: '.count($routes).' operations match the OpenAPI document.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function routePairs(Router $router): array
    {
        $pairs = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            $uri = trim($route->uri(), '/');
            if ($uri !== self::PREFIX && ! str_starts_with($uri, self::PREFIX.'/')) {
                continue;
            }
            $path = '/'.ltrim(substr($uri, strlen(self::PREFIX)), '/');
            if ($path === '/_test' || str_starts_with($path, '/_test/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $pairs[] = strtoupper($method).' '.self::normalise($path);
            }
        }

        return self::sorted($pairs);
    }

    /**
     * The guard each guarded route enforces, in the x-permission wording: the permission codes (comma-separated),
     * `authenticated` or `pending sign-in`, plus ` + reauth` when step-up is required. Unguarded routes are left
     * to the AC-01 route audit.
     *
     * @return array<string, string>
     */
    private function routeGuards(Router $router): array
    {
        $guards = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            $uri = trim($route->uri(), '/');
            if (! str_starts_with($uri, self::PREFIX.'/')) {
                continue;
            }
            $middleware = array_filter($route->gatherMiddleware(), 'is_string');
            $permissions = [];
            foreach ($middleware as $m) {
                if (str_starts_with($m, 'permission:')) {
                    array_push($permissions, ...explode(',', substr($m, strlen('permission:'))));
                }
            }
            $guard = match (true) {
                $permissions !== [] => implode(', ', array_unique($permissions)),
                in_array('authenticated', $middleware, true) => 'authenticated',
                in_array('auth.pending', $middleware, true) => 'pending sign-in',
                default => null,
            };
            if ($guard === null) {
                continue;
            }
            if (in_array('reauth', $middleware, true)) {
                $guard .= ' + reauth';
            }
            $path = self::normalise('/'.ltrim(substr($uri, strlen(self::PREFIX)), '/'));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $guards[strtoupper($method).' '.$path] = $guard;
            }
        }

        return $guards;
    }

    /**
     * Documented x-permission per operation; an operation without one documents "".
     *
     * @param  array<mixed>  $spec
     * @return array<string, string>
     */
    private function specGuards(array $spec): array
    {
        $guards = [];
        foreach ((array) ($spec['paths'] ?? []) as $path => $operations) {
            foreach ((array) $operations as $method => $operation) {
                if (in_array(strtolower((string) $method), self::HTTP_METHODS, true)) {
                    $guards[strtoupper((string) $method).' '.self::normalise((string) $path)] = trim((string) (((array) $operation)['x-permission'] ?? ''));
                }
            }
        }

        return $guards;
    }

    /**
     * @param  array<mixed>  $spec
     * @return list<string>
     */
    private function specPairs(array $spec): array
    {
        $pairs = [];
        foreach ((array) ($spec['paths'] ?? []) as $path => $operations) {
            foreach (array_keys((array) $operations) as $method) {
                if (in_array(strtolower((string) $method), self::HTTP_METHODS, true)) {
                    $pairs[] = strtoupper((string) $method).' '.self::normalise((string) $path);
                }
            }
        }

        return self::sorted($pairs);
    }

    /** Route `{widget?}` and OpenAPI `{widget}` compare equal. */
    private static function normalise(string $path): string
    {
        return (string) preg_replace('/\{([^}?]+)\??\}/', '{$1}', $path);
    }

    /**
     * @param  list<string>  $pairs
     * @return list<string>
     */
    private static function sorted(array $pairs): array
    {
        $pairs = array_values(array_unique($pairs));
        sort($pairs);

        return $pairs;
    }
}
