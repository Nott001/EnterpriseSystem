<?php

declare(strict_types=1);

namespace App\Providers;

use App\Adapters\AuditLoggerSettingsTrail;
use App\Adapters\IdentityActorDirectory;
use Illuminate\Support\ServiceProvider;
use Modules\Audit\Contracts\ActorDirectory;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Settings\Contracts\SettingsAuditTrail;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Cross-module adapters: a module declares the interface, the application wires the provider (01 §2).
        $this->app->singleton(ActorDirectory::class, IdentityActorDirectory::class);
        $this->app->singleton(SettingsAuditTrail::class, AuditLoggerSettingsTrail::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Settings can't reach the Audit contracts, so its personal fields are classified here (DATA-01).
        $this->app->make(ClassificationRegistry::class)->register('settings.privacy', [
            'dpo_name' => FieldClassification::PI,
            'dpo_contact' => FieldClassification::PI,
        ]);
    }
}
