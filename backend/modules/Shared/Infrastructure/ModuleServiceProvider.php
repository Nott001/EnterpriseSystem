<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base provider for every module: mounts Http/routes.php under /api/v1 (middleware group api.v1)
 * and loads Database/Migrations. Subclasses add bindings and listeners.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $path = $this->modulePath();

        if (is_file($path.'/Http/routes.php')) {
            Route::prefix('api/v1')->middleware('api.v1')->group($path.'/Http/routes.php');
        }

        if (is_dir($path.'/Database/Migrations')) {
            $this->loadMigrationsFrom($path.'/Database/Migrations');
        }
    }

    protected function modulePath(): string
    {
        return dirname((string) (new \ReflectionClass(static::class))->getFileName());
    }
}
