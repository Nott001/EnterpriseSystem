<?php

declare(strict_types=1);

namespace Modules\Reporting;

use Illuminate\Support\Facades\Event;
use Modules\Employees\Contracts\Events\EmployeeArchived;
use Modules\Employees\Contracts\Events\EmployeeRegistered;
use Modules\Employees\Contracts\Events\EmployeeUpdated;
use Modules\Payroll\Contracts\Events\PayRunReleased;
use Modules\Reporting\Application\Exports\ExportRegistry;
use Modules\Reporting\Application\Exports\RunBundle;
use Modules\Reporting\Application\FailedJobs;
use Modules\Reporting\Application\InMemoryDashboardWidgetRegistry;
use Modules\Reporting\Application\Widgets\HeadcountWidget;
use Modules\Reporting\Application\Widgets\PayrollStatusWidget;
use Modules\Reporting\Application\Widgets\PendingActionsWidget;
use Modules\Reporting\Application\Widgets\SalesMonthWidget;
use Modules\Reporting\Application\Widgets\SecurityWidget;
use Modules\Reporting\Application\Widgets\SystemWidget;
use Modules\Reporting\Application\Widgets\TodaySalesWidget;
use Modules\Reporting\Application\Widgets\TopProductsWidget;
use Modules\Reporting\Contracts\BundleExports;
use Modules\Reporting\Contracts\DashboardWidgetRegistry;
use Modules\Reporting\Infrastructure\Console\HeadcountSnapshotCommand;
use Modules\Reporting\Infrastructure\Console\PurgeExportsCommand;
use Modules\Reporting\Infrastructure\Console\RebuildCommand;
use Modules\Reporting\Infrastructure\Console\ReconcileCommand;
use Modules\Reporting\Infrastructure\DatabaseFailedJobs;
use Modules\Reporting\Infrastructure\Listeners\ProjectHeadcount;
use Modules\Reporting\Infrastructure\Listeners\ProjectPayRun;
use Modules\Reporting\Infrastructure\Listeners\ProjectRefund;
use Modules\Reporting\Infrastructure\Listeners\ProjectSale;
use Modules\Reporting\Infrastructure\Listeners\ProjectVoid;
use Modules\Reporting\Privacy\ExportRetentionHandler;
use Modules\Reporting\Privacy\PayrollEntryRetentionHandler;
use Modules\Reporting\Privacy\ReportingAnonymizer;
use Modules\Reporting\Privacy\ReportingPersonalData;
use Modules\Sales\Contracts\Events\RefundIssued;
use Modules\Sales\Contracts\Events\SaleCompleted;
use Modules\Sales\Contracts\Events\SaleVoided;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        FailedJobs::class => DatabaseFailedJobs::class,
        ExportRegistry::class => ExportRegistry::class,
        BundleExports::class => RunBundle::class,
    ];

    /** Projections (spec 11 §2): queued, after commit, idempotent (ADR 035 items 4 and 5). */
    private const LISTENERS = [
        SaleCompleted::class => ProjectSale::class,
        SaleVoided::class => ProjectVoid::class,
        RefundIssued::class => ProjectRefund::class,
        PayRunReleased::class => ProjectPayRun::class,
        EmployeeRegistered::class => ProjectHeadcount::class,
        EmployeeUpdated::class => ProjectHeadcount::class,
        EmployeeArchived::class => ProjectHeadcount::class,
    ];

    public function register(): void
    {
        // The registry holds the widgets; each widget resolves its dependencies only when it is built.
        $this->app->singleton(DashboardWidgetRegistry::class, function ($app): InMemoryDashboardWidgetRegistry {
            $registry = new InMemoryDashboardWidgetRegistry;
            $registry->register($app->make(SecurityWidget::class));
            $registry->register($app->make(SystemWidget::class));
            foreach ([TodaySalesWidget::class, SalesMonthWidget::class, TopProductsWidget::class, PayrollStatusWidget::class, HeadcountWidget::class, PendingActionsWidget::class] as $widget) {
                $registry->register($app->make($widget));
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([ExportRetentionHandler::class, PayrollEntryRetentionHandler::class], 'privacy.retention_handlers');
        $this->app->tag([ReportingAnonymizer::class], 'privacy.anonymizers');
        $this->app->tag([ReportingPersonalData::class], 'privacy.providers');

        foreach (self::LISTENERS as $event => $listener) {
            Event::listen($event, $listener);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([HeadcountSnapshotCommand::class, PurgeExportsCommand::class, RebuildCommand::class, ReconcileCommand::class]);
        }
    }
}
