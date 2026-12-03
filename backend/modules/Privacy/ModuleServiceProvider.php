<?php

declare(strict_types=1);

namespace Modules\Privacy;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Container\Container;
use Modules\Privacy\Application\Bundle\DsarBundleSource;
use Modules\Privacy\Application\PendingActions;
use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Privacy\Contracts\NoticeAcknowledgments;
use Modules\Privacy\Contracts\PrivacyPendingActions;
use Modules\Privacy\Infrastructure\Console\BreachRemindersCommand;
use Modules\Privacy\Infrastructure\Console\ControlsMatrixCommand;
use Modules\Privacy\Infrastructure\Console\RetentionCommand;
use Modules\Privacy\Infrastructure\DatabaseConsentRegistry;
use Modules\Privacy\Infrastructure\DatabaseNoticeAcknowledgments;
use Modules\Privacy\Infrastructure\DatabaseRetentionRules;
use Modules\Privacy\Infrastructure\Retention\DsarRetentionHandler;
use Modules\Privacy\Infrastructure\Retention\IncidentRetentionHandler;
use Modules\Privacy\Privacy\PrivacyPersonalData;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\ConsentRegistry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\RetentionHandler;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        NoticeAcknowledgments::class => DatabaseNoticeAcknowledgments::class,
        RetentionRules::class => DatabaseRetentionRules::class,
        PrivacyPendingActions::class => PendingActions::class,
        ConsentRegistry::class => DatabaseConsentRegistry::class,
    ];

    public function register(): void
    {
        $this->app->singleton(PrivacyParticipants::class, static function (Container $app): PrivacyParticipants {
            /** @var list<PersonalDataProvider> $providers */
            $providers = $app->tagged('privacy.providers');
            /** @var list<RetentionHandler> $handlers */
            $handlers = $app->tagged('privacy.retention_handlers');
            /** @var list<Anonymizer> $anonymizers */
            $anonymizers = $app->tagged('privacy.anonymizers');

            return new PrivacyParticipants($providers, $handlers, $anonymizers);
        });
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([PrivacyPersonalData::class], 'privacy.providers');
        $this->app->tag([DsarBundleSource::class], 'reporting.bundle_sources');
        $this->app->tag([DsarRetentionHandler::class, IncidentRetentionHandler::class], 'privacy.retention_handlers');

        if ($this->app->runningInConsole()) {
            $this->commands([RetentionCommand::class, BreachRemindersCommand::class, ControlsMatrixCommand::class]);
        }

        // 02:30 in Manila, one category at a time and never overlapping (ADR 037 item 17).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('privacy:retention')->dailyAt('02:30')->timezone('Asia/Manila')->withoutOverlapping();
            $schedule->command('privacy:breach-reminders')->everyFiveMinutes()->withoutOverlapping();
        });

        // DATA-01: the DSAR due period is configurable; the floor and ceiling are enforced by the schema.
        $schema = $this->app->make(SettingsSchema::class);
        $days = config('privacy.dsar_due_working_days');
        $schema->define(new SettingDefinition(
            'privacy', 'dsar_due_working_days', SettingType::Int, $days['default'], min: $days['min'], max: $days['max'],
        ));
    }
}
