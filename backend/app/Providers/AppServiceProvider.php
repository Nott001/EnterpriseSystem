<?php

declare(strict_types=1);

namespace App\Providers;

use App\Adapters\IdentityActorDirectory;
use Illuminate\Support\ServiceProvider;
use Modules\Audit\Contracts\ActorDirectory;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Cross-module adapters: a module declares the interface, the application wires the provider (01 §2).
        $this->app->singleton(ActorDirectory::class, IdentityActorDirectory::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
