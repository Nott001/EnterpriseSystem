<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

function writeSpec(string $yaml): string
{
    $path = tempnam(sys_get_temp_dir(), 'openapi').'.yaml';
    file_put_contents($path, $yaml);

    return $path;
}

it('passes for the real routes and docs/openapi.yaml', function (): void {
    $this->artisan('api:drift')->expectsOutputToContain('No drift')->assertSuccessful();
});

it('lists routes missing from the spec and spec paths missing from the routes', function (): void {
    Route::middleware('api.v1')->prefix('api/v1')->group(function (): void {
        Route::get('widgets/{widget}', fn () => 'x');
    });
    $spec = writeSpec(<<<'YAML'
    openapi: 3.1.0
    paths:
      /health:
        get: {}
      /health/ready:
        get: {}
      /gadgets:
        post: {}
    YAML);

    $this->artisan('api:drift', ['--spec' => $spec])
        ->expectsOutputToContain('Missing from the OpenAPI document: GET /widgets/{widget}')
        ->expectsOutputToContain('Missing from the routes: POST /gadgets')
        ->assertFailed();
});

it('ignores testing-only routes', function (): void {
    Route::middleware('api.v1')->prefix('api/v1')->group(function (): void {
        Route::get('_test/anything', fn () => 'x');
    });

    $this->artisan('api:drift')->assertSuccessful();
});

it('fails when a route guard and the documented x-permission disagree', function (): void {
    Route::middleware('api.v1')->prefix('api/v1')->group(function (): void {
        Route::get('widgets', fn () => 'x')->middleware('permission:users.read');
        Route::post('widgets', fn () => 'x')->middleware(['permission:users.manage', 'reauth']);
        Route::get('gadgets', fn () => 'x')->middleware('authenticated');
        Route::get('gizmos', fn () => 'x')->middleware('permission:users.read');
    });
    $spec = writeSpec(<<<'YAML'
    openapi: 3.1.0
    paths:
      /health:
        get: {}
      /health/ready:
        get: {}
      /widgets:
        get: { x-permission: users.manage }
        post: { x-permission: users.manage + reauth }
      /gadgets:
        get: { x-permission: authenticated }
      /gizmos:
        get: {}
    YAML);

    $this->artisan('api:drift', ['--spec' => $spec])
        ->expectsOutputToContain('Permission mismatch: GET /widgets guards "users.read", documents "users.manage"')
        ->expectsOutputToContain('Permission mismatch: GET /gizmos guards "users.read", documents ""')
        ->doesntExpectOutputToContain('POST /widgets guards')
        ->doesntExpectOutputToContain('GET /gadgets guards')
        ->assertFailed();
});
