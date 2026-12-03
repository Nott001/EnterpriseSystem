<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Normalises database rows for a PersonalDataSet: flat, ordered, and only scalar values. */
final class SubjectRows
{
    /**
     * @param  iterable<object|array<string, mixed>>  $rows
     * @return list<array<string, string|int|null>>
     */
    public static function from(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $clean = [];
            foreach (is_object($row) ? get_object_vars($row) : $row as $key => $value) {
                $clean[(string) $key] = match (true) {
                    $value === null => null,
                    is_bool($value) => (int) $value,
                    is_int($value), is_string($value) => $value,
                    is_scalar($value) => (string) $value,
                    default => (string) json_encode($value, JSON_THROW_ON_ERROR),
                };
            }
            $out[] = $clean;
        }

        return $out;
    }
}
