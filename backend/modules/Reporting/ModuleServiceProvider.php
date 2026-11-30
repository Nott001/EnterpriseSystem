<?php

declare(strict_types=1);

namespace Modules\Reporting;

use Modules\Reporting\Application\FailedJobs;
use Modules\Reporting\Application\InMemoryDashboardWidgetRegistry;
use Modules\Reporting\Application\Widgets\SecurityWidget;
use Modules\Reporting\Application\Widgets\SystemWidget;
use Modules\Reporting\Contracts\DashboardWidgetRegistry;
use Modules\Reporting\Infrastructure\DatabaseFailedJobs;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        FailedJobs::class => DatabaseFailedJobs::class,
    ];

    public function register(): void
    {
        // The registry holds the widgets; each widget resolves its dependencies only when it is built.
        $this->app->singleton(DashboardWidgetRegistry::class, function ($app): InMemoryDashboardWidgetRegistry {
            $registry = new InMemoryDashboardWidgetRegistry;
            $registry->register($app->make(SecurityWidget::class));
            $registry->register($app->make(SystemWidget::class));

            return $registry;
        });
    }
}
