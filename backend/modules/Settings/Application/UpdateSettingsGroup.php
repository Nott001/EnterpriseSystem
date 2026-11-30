<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\PanDetector;

/**
 * PATCH /settings/{group}: normalises the submitted values, validates every key against its definition (all
 * field errors at once, keyed by setting key), then hands them to the SettingsWriter.
 *
 * Normalisation: strings are trimmed and company.tin loses spaces and dashes. A null for a String setting is
 * read as "" because the framework turns empty JSON strings into null before validation.
 */
final readonly class UpdateSettingsGroup
{
    public const UNKNOWN_KEY = 'This field is not allowed.';

    public const READ_ONLY = "This setting can't be changed here.";

    public const PAN = 'This looks like a card number. Remove it.';

    public function __construct(
        private SettingsGroups $groups,
        private SettingsWriter $writer,
    ) {}

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function handle(string $group, array $values, string $ifMatch): SettingsGroupView
    {
        $definitions = [];
        foreach ($this->groups->definitions($group) as $definition) {
            $definitions[$definition->key] = $definition;
        }

        $errors = [];
        $clean = [];
        foreach ($values as $key => $value) {
            $key = (string) $key;
            $definition = $definitions[$key] ?? null;
            if ($definition === null) {
                $errors[$key] = [self::UNKNOWN_KEY];

                continue;
            }
            if ($definition->readOnly) {
                $errors[$key] = [self::READ_ONLY];

                continue;
            }
            $value = self::normalise($definition, $value);
            $message = $definition->violation($value);
            if ($message === null && is_string($value) && PanDetector::containsPan($value)) {
                $message = self::PAN;
            }
            if ($message !== null) {
                $errors[$key] = [$message];

                continue;
            }
            $clean[$key] = $value;
        }

        if ($errors !== []) {
            $count = count($errors);
            throw new DomainRuleViolation(
                'VALIDATION_FAILED',
                $count === 1 ? '1 field needs attention.' : "{$count} fields need attention.",
                ['errors' => $errors],
            );
        }

        return $this->writer->write($group, $clean, $ifMatch, 'settings.updated');
    }

    private static function normalise(SettingDefinition $definition, mixed $value): mixed
    {
        if ($definition->type === SettingType::String && $value === null) {
            $value = '';
        }
        if (! is_string($value)) {
            return $value;
        }
        $value = trim($value);
        if ($definition->group === 'company' && $definition->key === 'tin') {
            $value = (string) preg_replace('/[\s-]+/', '', $value);
        }

        return $value;
    }
}
