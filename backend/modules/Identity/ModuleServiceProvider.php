<?php

declare(strict_types=1);

namespace Modules\Identity;

use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Identity\Application\Account\AdvancesLoginStage;
use Modules\Identity\Application\Account\SessionLoginStageAdvancer;
use Modules\Identity\Application\Users\EmployeeAccountDisabler;
use Modules\Identity\Application\Users\SendsPasswordResetLink;
use Modules\Identity\Application\Users\UnwiredPasswordResetLink;
use Modules\Identity\Contracts\Authorizer;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Identity\Contracts\UserAccountExtensionSlot;
use Modules\Identity\Contracts\UserAccounts;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Identity\Domain\Passwords\BreachedPasswordList;
use Modules\Identity\Infrastructure\Auth\CurrentUserAuthorizer;
use Modules\Identity\Infrastructure\Auth\SessionCurrentUser;
use Modules\Identity\Infrastructure\DatabaseUserDirectory;
use Modules\Identity\Infrastructure\InMemoryUserAccountExtensionSlot;
use Modules\Identity\Infrastructure\NullEmployeeLookup;
use Modules\Identity\Infrastructure\Passwords\FileBreachedPasswordList;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\PermissionChecker;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** Audit subject type for user accounts. */
    public const SUBJECT_USER = 'user';

    /**
     * Account and user administration seams. AdvancesLoginStage and SendsPasswordResetLink get the
     * authentication implementations (LoginStageAdvancer, PasswordResetMail) when Task 4 merges.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AdvancesLoginStage::class => SessionLoginStageAdvancer::class,
        SendsPasswordResetLink::class => UnwiredPasswordResetLink::class,
        UserAccounts::class => EmployeeAccountDisabler::class,
    ];

    /** @var array<class-string, class-string> */
    public array $singletons = [
        BreachedPasswordList::class => FileBreachedPasswordList::class,
        EmployeeLookup::class => NullEmployeeLookup::class,
        UserAccountExtensionSlot::class => InMemoryUserAccountExtensionSlot::class,
        UserDirectory::class => DatabaseUserDirectory::class,
    ];

    public function register(): void
    {
        // One instance per request answers "who is signed in" for every caller (permission middleware, audit,
        // application services). Bound before Shared registers its null defaults (see Shared provider).
        $this->app->scoped(SessionCurrentUser::class);
        $this->app->scoped(CurrentUser::class, fn ($app) => $app->make(SessionCurrentUser::class));
        $this->app->scoped(ActorResolver::class, fn ($app) => $app->make(SessionCurrentUser::class));
        $this->app->scoped(PermissionChecker::class, fn ($app) => $app->make(SessionCurrentUser::class));
        $this->app->scoped(Authorizer::class, CurrentUserAuthorizer::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Session timeouts (SESS-03, ADR 021). Minutes and hours; bounds per 03.
        $schema = $this->app->make(SettingsSchema::class);
        $schema->define(new SettingDefinition('session', 'idle_minutes', SettingType::Int, 15, 5, 30));
        $schema->define(new SettingDefinition('session', 'cashier_idle_minutes', SettingType::Int, 15, 5, 30));
        $schema->define(new SettingDefinition('session', 'absolute_hours', SettingType::Int, 12, 1, 12));

        // LOG-03: personal information is redacted in audit changes.
        $this->app->make(ClassificationRegistry::class)->register(self::SUBJECT_USER, [
            'email' => FieldClassification::PI,
            'display_name' => FieldClassification::PI,
        ]);
    }
}
