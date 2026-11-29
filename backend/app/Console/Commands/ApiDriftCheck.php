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

        if ($missingFromSpec !== [] || $missingFromRoutes !== []) {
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
