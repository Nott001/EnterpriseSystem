<?php

declare(strict_types=1);

use App\Providers\ModuleLoader;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\DemoModule\ModuleServiceProvider as DemoProvider;

const MODULES = ['Audit', 'Catalog', 'Employees', 'Identity', 'Payroll', 'Privacy', 'Reporting', 'Sales', 'Settings', 'Shared'];

it('discovers every module provider', function (): void {
    $expected = array_map(fn (string $m): string => "Modules\\{$m}\\ModuleServiceProvider", MODULES);

    expect(ModuleLoader::discover(base_path('modules')))->toEqualCanonicalizing($expected);
});

it('registers every module provider with the application', function (string $module): void {
    expect(app()->getProviders("Modules\\{$module}\\ModuleServiceProvider"))->not->toBeEmpty();
})->with(MODULES);

it('mounts a module\'s routes under /api/v1 with the api.v1 middleware group', function (): void {
    app()->register(DemoProvider::class);
    Route::getRoutes()->refreshNameLookups();

    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'api/v1/demo-ping');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('api.v1');
});

it('gives every module a README stating what it owns', function (string $module): void {
    expect(file_get_contents(base_path("modules/{$module}/README.md")))->toContain('Owns');
})->with(MODULES);
