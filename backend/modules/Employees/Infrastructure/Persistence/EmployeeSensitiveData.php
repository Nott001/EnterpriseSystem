<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure\Persistence;

use Illuminate\Support\Facades\Crypt;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Domain\GovernmentId;
use Modules\Employees\Domain\GovernmentIdKind;
use Modules\Shared\Application\Security\BlindIndexer;

/**
 * Maps the API's sensitive fields onto hr_employees (CRY-03, 01b §6.3): single encrypted columns, three
 * encrypted JSON groups, and the two plain-but-restricted columns civil_status and dependents. Values in and out
 * are plaintext; only this class touches ciphertexts and blind indexes.
 */
final class EmployeeSensitiveData
{
    /** API field => encrypted column, for fields stored one per column. */
    private const SINGLE = [
        'birthdate' => 'birthdate_enc',
        'sss' => 'sss_enc',
        'tin' => 'tin_enc',
        'philhealth' => 'philhealth_enc',
        'pagibig' => 'pagibig_enc',
        'bank_account' => 'bank_account_enc',
    ];

    /** Encrypted JSON column => [API field => key inside the JSON]. */
    private const GROUPS = [
        'contact_enc' => ['mobile' => 'mobile', 'personal_email' => 'personal_email', 'street' => 'street', 'barangay' => 'barangay'],
        'emergency_enc' => ['emergency_name' => 'name', 'emergency_relationship' => 'relationship', 'emergency_phone' => 'phone'],
        'education_enc' => ['education_attainment' => 'attainment', 'education_school' => 'school', 'education_year' => 'year'],
    ];

    private const BLIND_INDEXED = ['sss' => 'sss_bidx', 'tin' => 'tin_bidx'];

    public function __construct(private readonly BlindIndexer $indexer) {}

    /**
     * Every sensitive field in plaintext (null when not set).
     *
     * @return array<string, string|int|null>
     */
    public function read(EmployeeRecord $employee): array
    {
        $values = [
            'civil_status' => $employee->civil_status,
            'dependents' => $employee->dependents,
        ];
        foreach (self::SINGLE as $field => $column) {
            $values[$field] = self::decrypt($employee->getAttribute($column));
        }
        foreach (self::GROUPS as $column => $map) {
            $json = self::decrypt($employee->getAttribute($column));
            /** @var array<string, string|int|null> $group */
            $group = $json === null ? [] : (array) json_decode($json, true, 4, JSON_THROW_ON_ERROR);
            foreach ($map as $field => $key) {
                $values[$field] = $group[$key] ?? null;
            }
        }

        return $values;
    }

    /**
     * Writes the given sensitive fields (others are left as they are). Government IDs arrive as validated
     * GovernmentId objects; null clears a field.
     *
     * @param  array<string, string|int|GovernmentId|null>  $changes
     */
    public function write(EmployeeRecord $employee, array $changes): void
    {
        foreach (['civil_status', 'dependents'] as $plain) {
            if (array_key_exists($plain, $changes)) {
                $employee->setAttribute($plain, $changes[$plain]);
            }
        }
        foreach (self::SINGLE as $field => $column) {
            if (! array_key_exists($field, $changes)) {
                continue;
            }
            $value = $changes[$field];
            $plain = $value instanceof GovernmentId ? $value->digits : ($value === null ? null : (string) $value);
            $employee->setAttribute($column, $plain === null ? null : Crypt::encryptString($plain));
            if (isset(self::BLIND_INDEXED[$field])) {
                $employee->setAttribute(
                    self::BLIND_INDEXED[$field],
                    $value instanceof GovernmentId ? $this->indexer->index($value->blindIndexInput()) : null,
                );
            }
        }
        $current = null;
        foreach (self::GROUPS as $column => $map) {
            if (array_intersect_key($changes, $map) === []) {
                continue;
            }
            $current ??= $this->read($employee);
            $group = [];
            foreach ($map as $field => $key) {
                $value = array_key_exists($field, $changes) ? $changes[$field] : $current[$field];
                if ($value !== null && $value !== '') {
                    $group[$key] = $value instanceof GovernmentId ? $value->digits : $value;
                }
            }
            $employee->setAttribute($column, $group === [] ? null : Crypt::encryptString((string) json_encode($group, JSON_THROW_ON_ERROR)));
        }
    }

    /** Blind index of a government ID, for duplicate checks and exact search. */
    public function blindIndex(GovernmentId $id): string
    {
        return $this->indexer->index($id->blindIndexInput());
    }

    /**
     * What a GET shows for each sensitive field (ADR 028 items 2 and 4): whether it is set, and the last four
     * digits for government IDs and the bank account.
     *
     * @param  array<string, string|int|null>  $plain  From read().
     * @return array<string, array{set: bool, hint: string|null}>
     */
    public static function masked(array $plain): array
    {
        $masked = [];
        foreach (EmployeeFields::SENSITIVE as $field) {
            $value = $plain[$field] ?? null;
            $set = $value !== null && $value !== '';
            $hint = null;
            if ($set && in_array($field, EmployeeFields::LAST_FOUR, true)) {
                $hint = '•••• '.substr(preg_replace('/\D/', '', (string) $value) ?? '', -4);
            }
            $masked[$field] = ['set' => $set, 'hint' => $hint];
        }

        return $masked;
    }

    /** Display form of a revealed value: government IDs formatted, the rest as stored. */
    public static function display(string $field, string|int|null $value): string|int|null
    {
        $kind = GovernmentIdKind::tryFrom($field);
        if ($kind !== null && is_string($value) && $value !== '') {
            return GovernmentId::fromStored($kind, $value)->display();
        }

        return $value;
    }

    private static function decrypt(mixed $payload): ?string
    {
        return is_string($payload) && $payload !== '' ? Crypt::decryptString($payload) : null;
    }
}
