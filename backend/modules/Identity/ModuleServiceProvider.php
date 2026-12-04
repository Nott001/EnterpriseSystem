<?php

declare(strict_types=1);

namespace Modules\Identity;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Identity\Application\Account\AdvancesLoginStage;
use Modules\Identity\Application\Account\AvatarStorage;
use Modules\Identity\Application\Account\SessionLoginStageAdvancer;
use Modules\Identity\Application\Auth\PasswordResetService;
use Modules\Identity\Application\Auth\SupervisorCheck;
use Modules\Identity\Application\Users\EmployeeAccountDisabler;
use Modules\Identity\Application\Users\SendsPasswordResetLink;
use Modules\Identity\Contracts\AccessReviewSource;
use Modules\Identity\Contracts\AccountSecurity;
use Modules\Identity\Contracts\Authorizer;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Identity\Contracts\SessionTerminal;
use Modules\Identity\Contracts\SupervisorCredentials;
use Modules\Identity\Contracts\UserAccountExtensionSlot;
use Modules\Identity\Contracts\UserAccounts;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Domain\Passwords\BreachedPasswordList;
use Modules\Identity\Infrastructure\Auth\ConsoleDemoActor;
use Modules\Identity\Infrastructure\Auth\CurrentUserAuthorizer;
use Modules\Identity\Infrastructure\Auth\SessionCurrentUser;
use Modules\Identity\Infrastructure\Auth\SessionTerminalStore;
use Modules\Identity\Infrastructure\Console\CreateSuperAdminCommand;
use Modules\Identity\Infrastructure\Console\PurgeIdentityDataCommand;
use Modules\Identity\Infrastructure\Console\TestLoginCommand;
use Modules\Identity\Infrastructure\Console\TestMfaCommand;
use Modules\Identity\Infrastructure\DatabaseAccessReviewSource;
use Modules\Identity\Infrastructure\DatabaseAccountSecurity;
use Modules\Identity\Infrastructure\DatabaseUserDirectory;
use Modules\Identity\Infrastructure\InMemoryUserAccountExtensionSlot;
use Modules\Identity\Infrastructure\NullEmployeeLookup;
use Modules\Identity\Infrastructure\Passwords\FileBreachedPasswordList;
use Modules\Identity\Infrastructure\S3AvatarStorage;
use Modules\Identity\Privacy\AccountAnonymizer;
use Modules\Identity\Privacy\AccountRetentionHandler;
use Modules\Identity\Privacy\LoginAttemptRetentionHandler;
use Modules\Identity\Privacy\PasswordResetRetentionHandler;
use Modules\Identity\Privacy\UserPersonalData;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\PermissionChecker;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** Audit subject type for user accounts. */
    public const SUBJECT_USER = 'user';

    /**
     * Account and user administration seams, served by the authentication backend: the stage advance
     * delegates to LoginStageAdvancer, and reset links come from PasswordResetService.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AdvancesLoginStage::class => SessionLoginStageAdvancer::class,
        SendsPasswordResetLink::class => PasswordResetService::class,
        UserAccounts::class => EmployeeAccountDisabler::class,
    ];

    /** @var array<class-string, class-string> */
    public array $singletons = [
        BreachedPasswordList::class => FileBreachedPasswordList::class,
        UserAccountExtensionSlot::class => InMemoryUserAccountExtensionSlot::class,
        UserDirectory::class => DatabaseUserDirectory::class,
        SupervisorCredentials::class => SupervisorCheck::class,
        AccountSecurity::class => DatabaseAccountSecurity::class,
        AccessReviewSource::class => DatabaseAccessReviewSource::class,
        AvatarStorage::class => S3AvatarStorage::class,
    ];

    public function register(): void
    {
        // One instance per request answers "who is signed in" for every caller (permission middleware, audit,
        // application services). Bound before Shared registers its null defaults (see Shared provider).
        $this->app->scoped(SessionCurrentUser::class);
        $this->app->scoped(CurrentUser::class, fn ($app) => $app->make(SessionCurrentUser::class));
        $this->app->scoped(SessionTerminal::class, fn ($app) => $app->make(SessionTerminalStore::class));
        $this->app->scoped(ActorResolver::class, fn ($app) => $app->make(SessionCurrentUser::class));
        $this->app->scoped(PermissionChecker::class, fn ($app) => $app->make(SessionCurrentUser::class));
        $this->app->scoped(Authorizer::class, CurrentUserAuthorizer::class);
        $this->app->singleton(DemoActor::class, ConsoleDemoActor::class);

        // The Employees module (registered first: providers load in name order) binds the real lookup in spec 07;
        // this null one is only the fallback.
        $this->app->singletonIf(EmployeeLookup::class, NullEmployeeLookup::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([AccountRetentionHandler::class, LoginAttemptRetentionHandler::class, PasswordResetRetentionHandler::class], 'privacy.retention_handlers');
        $this->app->tag([AccountAnonymizer::class], 'privacy.anonymizers');
        $this->app->tag([UserPersonalData::class], 'privacy.providers');

        $this->loadViewsFrom(__DIR__.'/Resources/views', 'identity');

        if ($this->app->runningInConsole()) {
            $this->commands([CreateSuperAdminCommand::class, PurgeIdentityDataCommand::class]);

            // Two-process race tests (Review Focus 1 and 2) only.
            if ($this->app->environment('testing')) {
                $this->commands([TestLoginCommand::class, TestMfaCommand::class]);
            }
        }
        // 18:10 UTC = 02:10 in Manila, after the idempotency purge.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('iam:purge')->dailyAt('18:10');
        });

        // Session timeouts, lockout threshold, password minimum and MFA roles are the Settings module's
        // `security` group (spec 06, ADR 026 item 4); Identity reads them through SettingsReader.

        // LOG-03: personal information is redacted in audit changes.
        $this->app->make(ClassificationRegistry::class)->register(self::SUBJECT_USER, [
            'email' => FieldClassification::PI,
            'display_name' => FieldClassification::PI,
        ]);
    }
}
