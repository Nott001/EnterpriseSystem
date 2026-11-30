<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/** Registers every modules/<Module>/ModuleServiceProvider.php (01 §4). */
final class ModuleLoader extends ServiceProvider
{
    public function register(): void
    {
        foreach (self::discover($this->app->basePath('modules')) as $provider) {
            $this->app->register($provider);
        }
    }

    /**
     * @return list<class-string<ServiceProvider>>
     */
    public static function discover(string $modulesPath): array
    {
        $providers = [];
        foreach (glob($modulesPath.'/*/ModuleServiceProvider.php') ?: [] as $file) {
            /** @var class-string<ServiceProvider> $class */
            $class = 'Modules\\'.basename(dirname($file)).'\\ModuleServiceProvider';
            $providers[] = $class;
        }
        sort($providers);

        return $providers;
    }
}
