<?php

declare(strict_types=1);

namespace Modules\Audit\Domain;

/** Builds the redacted before/after diff stored in aud_logs.changes (LOG-01). */
final class ChangeSet
{
    public const REDACTED = '[REDACTED]';

    private const SENSITIVE_KEYS = ['password', 'password_hash', 'secret', 'token', 'recovery_codes'];

    private const SENSITIVE_SUFFIXES = ['_enc', '_hash', '_token', '_secret'];

    /**
     * Only keys whose values differ (strictly) are kept. Values of fields the caller marks sensitive
     * and of secret-like keys (at any depth) become "[REDACTED]".
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  callable(string): bool  $isSensitive  Field-level rule, e.g. "classified PI or SPI".
     * @return array{before: array<string, mixed>, after: array<string, mixed>}|null Null when nothing changed.
     */
    public static function diff(array $before, array $after, callable $isSensitive): ?array
    {
        $changes = ['before' => [], 'after' => []];

        foreach (array_keys($before + $after) as $field) {
            $field = (string) $field;
            $inBefore = array_key_exists($field, $before);
            $inAfter = array_key_exists($field, $after);
            if ($inBefore && $inAfter && $before[$field] === $after[$field]) {
                continue;
            }

            $redact = self::isAlwaysSensitive($field) || $isSensitive($field);
            if ($inBefore) {
                $changes['before'][$field] = $redact ? self::REDACTED : self::redactNested($before[$field]);
            }
            if ($inAfter) {
                $changes['after'][$field] = $redact ? self::REDACTED : self::redactNested($after[$field]);
            }
        }

        return $changes['before'] === [] && $changes['after'] === [] ? null : $changes;
    }

    public static function isAlwaysSensitive(string $key): bool
    {
        $key = strtolower($key);
        if ($key === 'last_hash') {
            return false;
        }
        if (in_array($key, self::SENSITIVE_KEYS, true)) {
            return true;
        }
        foreach (self::SENSITIVE_SUFFIXES as $suffix) {
            if (str_ends_with($key, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private static function redactNested(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && self::isAlwaysSensitive($key) ? self::REDACTED : self::redactNested($item);
        }

        return $value;
    }
}
