<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

/**
 * A setting a module declares: its type, default and bounds. min/max bound the value of an Int and
 * the length (characters) of a String; allowed lists the permitted values (required for an Enum).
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
        $typeOk = match ($this->type) {
            SettingType::Int => is_int($value) && $this->withinBounds($value),
            SettingType::Bool => is_bool($value),
            SettingType::String, SettingType::Enum => is_string($value) && $this->withinBounds(mb_strlen($value)),
            SettingType::Json => is_array($value),
        };

        return $typeOk && ($this->allowed === null || in_array($value, $this->allowed, true));
    }

    public function equals(self $other): bool
    {
        return $this->group === $other->group
            && $this->key === $other->key
            && $this->type === $other->type
            && $this->default === $other->default
            && $this->min === $other->min
            && $this->max === $other->max
            && $this->allowed === $other->allowed;
    }

    private function withinBounds(int $measure): bool
    {
        return ($this->min === null || $measure >= $this->min) && ($this->max === null || $measure <= $this->max);
    }
}
