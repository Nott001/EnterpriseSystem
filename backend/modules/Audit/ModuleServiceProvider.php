<?php

declare(strict_types=1);

namespace Modules\Audit;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Audit\Application\AuditArchiveStore;
use Modules\Audit\Application\AuditContextProvider;
use Modules\Audit\Application\AuditLogReader;
use Modules\Audit\Application\AuditLogStore;
use Modules\Audit\Application\HashChainAuditLogger;
use Modules\Audit\Application\InMemoryClassificationRegistry;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditTrailExport;
use Modules\Audit\Contracts\AuditTrailQuery;
use Modules\Audit\Contracts\ChainStatus;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Infrastructure\AuditTrailExportAdapter;
use Modules\Audit\Infrastructure\Console\ArchiveAuditDayCommand;
use Modules\Audit\Infrastructure\Console\AuditTestBurstCommand;
use Modules\Audit\Infrastructure\Console\VerifyAuditChainCommand;
use Modules\Audit\Infrastructure\DatabaseAuditLogReader;
use Modules\Audit\Infrastructure\DatabaseAuditLogStore;
use Modules\Audit\Infrastructure\DatabaseAuditTrailQuery;
use Modules\Audit\Infrastructure\DatabaseChainStatus;
use Modules\Audit\Infrastructure\RequestAuditContextProvider;
use Modules\Audit\Infrastructure\S3AuditArchiveStore;
use Modules\Audit\Privacy\AuditArchiveHandler;
use Modules\Audit\Privacy\AuditPersonalData;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ClassificationRegistry::class => InMemoryClassificationRegistry::class,
        AuditLogStore::class => DatabaseAuditLogStore::class,
        AuditTrailQuery::class => DatabaseAuditTrailQuery::class,
        AuditLogReader::class => DatabaseAuditLogReader::class,
        AuditArchiveStore::class => S3AuditArchiveStore::class,
        ChainStatus::class => DatabaseChainStatus::class,
        AuditTrailExport::class => AuditTrailExportAdapter::class,
    ];

    public function register(): void
    {
        // Per request: the context follows the current request and actor.
        $this->app->scoped(AuditContextProvider::class, RequestAuditContextProvider::class);
        $this->app->scoped(AuditLogger::class, HashChainAuditLogger::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([AuditArchiveHandler::class], 'privacy.retention_handlers');
        $this->app->tag([AuditPersonalData::class], 'privacy.providers');

        if ($this->app->runningInConsole()) {
            $this->commands([ArchiveAuditDayCommand::class, VerifyAuditChainCommand::class]);

            if ($this->app->environment('testing')) {
                $this->commands([AuditTestBurstCommand::class]);
            }
        }

        // 18:20 and 18:30 UTC = 02:20 and 02:30 in Manila, after the purges (LOG-02).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('audit:verify')->dailyAt('18:20');
            $schedule->command('audit:export')->dailyAt('18:30');
        });
    }
}
