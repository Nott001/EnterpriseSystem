<?php

declare(strict_types=1);

namespace Modules\Payroll;

use Modules\Payroll\Contracts\PayrollReader;
use Modules\Payroll\Infrastructure\DatabasePayrollReader;
use Modules\Payroll\Privacy\PayrollAnonymizer;
use Modules\Payroll\Privacy\PayrollPersonalData;
use Modules\Payroll\Privacy\PayrollRecordRetentionHandler;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PayrollReader::class => DatabasePayrollReader::class,
    ];

    public const WEEKEND_PREVIOUS_BUSINESS_DAY = 'previous_business_day';

    public const WEEKEND_KEEP = 'keep';

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([PayrollRecordRetentionHandler::class], 'privacy.retention_handlers');
        $this->app->tag([PayrollAnonymizer::class], 'privacy.anonymizers');
        $this->app->tag([PayrollPersonalData::class], 'privacy.providers');

        // The `payroll` settings group (ADR 034 item 8), shown as the "Payroll" tab on the Settings page.
        $schema = $this->app->make(SettingsSchema::class);
        foreach ([1, 2, 3, 4] as $n) {
            $schema->define(new SettingDefinition('payroll', "other_deduction_label_{$n}", SettingType::String, "Other {$n}", min: 1, max: 40));
        }
        $schema->define(new SettingDefinition('payroll', 'weekend_pay_date', SettingType::Enum, self::WEEKEND_PREVIOUS_BUSINESS_DAY,
            allowed: [self::WEEKEND_PREVIOUS_BUSINESS_DAY, self::WEEKEND_KEEP]));
    }
}
