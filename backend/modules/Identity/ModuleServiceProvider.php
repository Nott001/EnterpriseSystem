<?php

declare(strict_types=1);

namespace Modules\Identity;

use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** Audit subject type for user accounts. */
    public const SUBJECT_USER = 'user';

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
