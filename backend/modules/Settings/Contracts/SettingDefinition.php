<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

/**
 * A setting a module declares: its type, default and bounds. min/max bound the value of an Int and
 * the length (characters) of a String; allowed lists the permitted values (required for an Enum). On a Json
 * setting, allowed means "a list of unique items, each one of these". pattern (a PCRE) further restricts a
 * String. readOnly settings are shown by the settings API but written only by their own use case (e.g. the logo).
 */
final readonly class SettingDefinition
{
    private const GROUP_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/';

    private const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /**
     * @param  list<int|string>|null  $allowed
     */
    public function __construct(
        public string $group,
        public string $key,
        public SettingType $type,
        public mixed $default,
        public ?int $min = null,
        public ?int $max = null,
        public ?array $allowed = null,
        public ?string $pattern = null,
        public ?string $patternMessage = null,
        public bool $readOnly = false,
    ) {
        if (preg_match(self::GROUP_PATTERN, $group) !== 1 || preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException('Setting group (max 32) and key (max 64) must be snake_case codes.');
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw new \InvalidArgumentException("Setting {$group}.{$key}: min is greater than max.");
        }
        if ($type === SettingType::Enum && ($allowed === null || $allowed === [])) {
            throw new \InvalidArgumentException("Setting {$group}.{$key}: an Enum needs its allowed values.");
        }
        if (! $this->accepts($default)) {
            throw new \InvalidArgumentException("Setting {$group}.{$key}: the default does not satisfy the definition.");
        }
    }

    /** True when the value has the right type and lies within the bounds and allowed values. */
    public function accepts(mixed $value): bool
    {
        return $this->violation($value) === null;
    }

    /** A plain message saying why the value is refused, or null when it is valid. */
    public function violation(mixed $value): ?string
    {
        return match ($this->type) {
            SettingType::Int => $this->intViolation($value),
            SettingType::Bool => is_bool($value) ? null : 'Must be true or false.',
            SettingType::String => $this->stringViolation($value),
            SettingType::Enum => is_string($value) && $this->withinBounds(mb_strlen($value)) && $this->isAllowed($value)
                ? null : 'Choose one of the listed options.',
            SettingType::Json => $this->jsonViolation($value),
        };
    }

    private function intViolation(mixed $value): ?string
    {
        if (! is_int($value)) {
            return 'Must be a whole number.';
        }
        if (! $this->withinBounds($value)) {
            return match (true) {
                $this->min !== null && $this->max !== null => "Must be between {$this->min} and {$this->max}.",
                $this->min !== null => "Must be at least {$this->min}.",
                default => "Must be at most {$this->max}.",
            };
        }

        return $this->isAllowed($value) ? null : 'Choose one of the listed options.';
    }

    private function stringViolation(mixed $value): ?string
    {
        if (! is_string($value)) {
            return 'Must be text.';
        }
        $length = mb_strlen($value);
        if ($this->min !== null && $length < $this->min) {
            return $this->min === 1 ? 'Required.' : "Must be at least {$this->min} characters.";
        }
        if ($this->max !== null && $length > $this->max) {
            return "Must be at most {$this->max} characters.";
        }
        if ($this->pattern !== null && preg_match($this->pattern, $value) !== 1) {
            return $this->patternMessage ?? 'Has an invalid format.';
        }

        return $this->isAllowed($value) ? null : 'Choose one of the listed options.';
    }

    private function jsonViolation(mixed $value): ?string
    {
        if (! is_array($value)) {
            return 'Must be a list or an object.';
        }
        if ($this->allowed === null) {
            return null;
        }
        $ok = array_is_list($value)
            && count(array_unique($value, SORT_REGULAR)) === count($value)
            && array_filter($value, fn ($item) => ! in_array($item, $this->allowed, true)) === [];

        return $ok ? null : 'Choose only from the listed options, each once.';
    }

    private function isAllowed(mixed $value): bool
    {
        return $this->allowed === null || in_array($value, $this->allowed, true);
    }

    public function equals(self $other): bool
    {
        return $this->group === $other->group
            && $this->key === $other->key
            && $this->type === $other->type
            && $this->default === $other->default
            && $this->min === $other->min
            && $this->max === $other->max
            && $this->allowed === $other->allowed
            && $this->pattern === $other->pattern
            && $this->readOnly === $other->readOnly;
    }

    private function withinBounds(int $measure): bool
    {
        return ($this->min === null || $measure >= $this->min) && ($this->max === null || $measure <= $this->max);
    }
}
