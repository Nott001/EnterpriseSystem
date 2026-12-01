<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/**
 * A profile's custom product fields (spec 08 §2, ADR 029 items 6 and 7). Each field:
 * key, label, type (text, number, select, boolean), required, show_on_tile, show_on_receipt, plus
 * options (select only), format and max_length (text only). Number values are whole numbers.
 * Text formats are named, never a free regular expression: none, digits, alphanumeric or isbn.
 */
final readonly class AttributeSchema
{
    public const MAX_FIELDS = 20;

    public const MAX_OPTIONS = 50;

    public const TYPES = ['text', 'number', 'select', 'boolean'];

    public const FORMATS = ['none', 'digits', 'alphanumeric', 'isbn'];

    public const NUMBER_MIN = -999_999_999;

    public const NUMBER_MAX = 999_999_999;

    /** @param list<array{key: string, label: string, type: string, required: bool, options: list<string>, format: string, max_length: int|null, show_on_tile: bool, show_on_receipt: bool}> $fields */
    private function __construct(public array $fields) {}

    /**
     * Checks and normalises a schema sent by the admin. Problems use paths like `attribute_schema.2.key`.
     *
     * @param  array<mixed>  $input
     * @return array{0: self|null, 1: list<Problem>}
     */
    public static function parse(array $input): array
    {
        $problems = [];
        if (! array_is_list($input) || count($input) > self::MAX_FIELDS) {
            return [null, [new Problem('attribute_schema', 'Use at most '.self::MAX_FIELDS.' custom fields.')]];
        }
        $fields = [];
        $keys = [];
        foreach ($input as $i => $raw) {
            $at = "attribute_schema.{$i}";
            if (! is_array($raw)) {
                $problems[] = new Problem($at, 'Each custom field must be an object.');

                continue;
            }
            $key = $raw['key'] ?? null;
            $label = $raw['label'] ?? null;
            $type = $raw['type'] ?? null;
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]{0,31}$/', $key) !== 1) {
                $problems[] = new Problem("{$at}.key", 'Use 1 to 32 lower-case letters, digits or _, starting with a letter.');
            } elseif (isset($keys[$key])) {
                $problems[] = new Problem("{$at}.key", 'Each key must be unique.');
            } else {
                $keys[$key] = true;
            }
            if (! is_string($label) || trim($label) === '' || mb_strlen(trim($label)) > 64) {
                $problems[] = new Problem("{$at}.label", 'Enter a label of up to 64 characters.');
            }
            if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
                $problems[] = new Problem("{$at}.type", 'Choose text, number, select or yes/no.');
                $type = 'text';
            }
            foreach (['required', 'show_on_tile', 'show_on_receipt'] as $flag) {
                if (array_key_exists($flag, $raw) && ! is_bool($raw[$flag])) {
                    $problems[] = new Problem("{$at}.{$flag}", 'Must be true or false.');
                }
            }
            $options = [];
            if ($type === 'select') {
                $rawOptions = $raw['options'] ?? null;
                if (! is_array($rawOptions) || ! array_is_list($rawOptions) || $rawOptions === [] || count($rawOptions) > self::MAX_OPTIONS) {
                    $problems[] = new Problem("{$at}.options", 'Give 1 to '.self::MAX_OPTIONS.' options.');
                } else {
                    foreach ($rawOptions as $option) {
                        if (! is_string($option) || trim($option) === '' || mb_strlen(trim($option)) > 64) {
                            $problems[] = new Problem("{$at}.options", 'Each option needs 1 to 64 characters.');

                            break;
                        }
                        $options[] = trim($option);
                    }
                    if (count(array_unique($options)) !== count($options)) {
                        $problems[] = new Problem("{$at}.options", 'Options must be unique.');
                    }
                }
            } elseif (isset($raw['options']) && $raw['options'] !== []) {
                $problems[] = new Problem("{$at}.options", 'Only select fields have options.');
            }
            $format = 'none';
            $maxLength = null;
            if ($type === 'text') {
                $format = $raw['format'] ?? 'none';
                if (! is_string($format) || ! in_array($format, self::FORMATS, true)) {
                    $problems[] = new Problem("{$at}.format", 'Choose a format: none, digits, alphanumeric or ISBN.');
                    $format = 'none';
                }
                $maxLength = $raw['max_length'] ?? 255;
                if (! is_int($maxLength) || $maxLength < 1 || $maxLength > 255) {
                    $problems[] = new Problem("{$at}.max_length", 'Use a maximum length from 1 to 255.');
                    $maxLength = 255;
                }
            } elseif ((isset($raw['format']) && $raw['format'] !== 'none') || isset($raw['max_length'])) {
                $problems[] = new Problem("{$at}.format", 'Only text fields have a format and maximum length.');
            }
            $fields[] = [
                'key' => is_string($key) ? $key : '',
                'label' => is_string($label) ? trim($label) : '',
                'type' => $type,
                'required' => ($raw['required'] ?? false) === true,
                'options' => $options,
                'format' => $format,
                'max_length' => $maxLength,
                'show_on_tile' => ($raw['show_on_tile'] ?? false) === true,
                'show_on_receipt' => ($raw['show_on_receipt'] ?? false) === true,
            ];
        }

        return $problems === [] ? [new self($fields), []] : [null, $problems];
    }

    /** Rebuilds a schema already stored (it was valid when saved). */
    public static function fromStored(mixed $stored): self
    {
        [$schema] = self::parse(is_array($stored) ? $stored : []);

        return $schema ?? new self([]);
    }

    /**
     * Checks a placement's values against the schema. Unknown keys and wrong types are problems; a missing optional
     * value is fine. Paths are `<prefix>.<key>`. Saving a placement skips the required check (publish enforces it),
     * so tiles can be placed before their values are filled in.
     *
     * @param  array<mixed>|null  $values
     * @return list<Problem>
     */
    public function check(?array $values, string $prefix, bool $enforceRequired = true): array
    {
        $values ??= [];
        $problems = [];
        $known = array_column($this->fields, null, 'key');
        foreach (array_keys($values) as $key) {
            if (! isset($known[$key])) {
                $problems[] = new Problem("{$prefix}.{$key}", 'This profile has no custom field with this key.');
            }
        }
        foreach ($this->fields as $field) {
            $path = "{$prefix}.{$field['key']}";
            $value = $values[$field['key']] ?? null;
            if ($value === null || $value === '') {
                if ($field['required'] && $enforceRequired) {
                    $problems[] = new Problem($path, "{$field['label']} is required.");
                }

                continue;
            }
            $message = self::valueProblem($field, $value);
            if ($message !== null) {
                $problems[] = new Problem($path, $message);
            }
        }

        return $problems;
    }

    /** @return list<array{key: string, label: string, type: string, required: bool, options: list<string>, format: string, max_length: int|null, show_on_tile: bool, show_on_receipt: bool}> */
    public function toArray(): array
    {
        return $this->fields;
    }

    /** @param array{key: string, label: string, type: string, required: bool, options: list<string>, format: string, max_length: int|null, show_on_tile: bool, show_on_receipt: bool} $field */
    private static function valueProblem(array $field, mixed $value): ?string
    {
        $label = $field['label'];

        return match ($field['type']) {
            'boolean' => is_bool($value) ? null : "{$label} must be yes or no.",
            'number' => is_int($value) && $value >= self::NUMBER_MIN && $value <= self::NUMBER_MAX ? null : "{$label} must be a whole number.",
            'select' => is_string($value) && in_array($value, $field['options'], true) ? null : "Choose one of the options for {$label}.",
            default => self::textProblem($field, $value),
        };
    }

    /** @param array{label: string, format: string, max_length: int|null} $field */
    private static function textProblem(array $field, mixed $value): ?string
    {
        $label = $field['label'];
        $max = $field['max_length'] ?? 255;
        if (! is_string($value) || mb_strlen($value) > $max) {
            return "{$label} must be text of up to {$max} characters.";
        }

        return match ($field['format']) {
            'digits' => preg_match('/^\d+$/', $value) === 1 ? null : "{$label} must contain digits only.",
            'alphanumeric' => preg_match('/^[A-Za-z0-9]+$/', $value) === 1 ? null : "{$label} must contain letters and digits only.",
            'isbn' => Isbn::isValid($value) ? null : "{$label} must be a valid ISBN-10 or ISBN-13.",
            default => null,
        };
    }
}
