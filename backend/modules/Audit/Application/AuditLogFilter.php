<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Illuminate\Validation\ValidationException;
use Modules\Audit\Contracts\ActorDirectory;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Shared\Domain\Ulid;

/**
 * The viewer's filters, shared by the list and the export. Every value is an exact match (no wildcards, so `%` and
 * `_` match literally); `module` is the action prefix before the first dot. `from` and `to` are ISO 8601 timestamps
 * with an offset and form the half-open range [from, to). `actor` is a username: an unknown one matches nothing.
 */
final readonly class AuditLogFilter
{
    public const FIELDS = ['from', 'to', 'actor', 'module', 'action', 'subject_type', 'subject_id', 'outcome', 'ip'];

    private const MAX_CODE = 64;

    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})$/';

    /**
     * @param  array<string, string>  $input  The filters as given (for the export's audit row).
     */
    private function __construct(
        public array $input,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public ?string $actorUlid = null,
        public bool $matchesNothing = false,
        public ?string $module = null,
        public ?string $action = null,
        public ?string $subjectType = null,
        public ?string $subjectUlid = null,
        public ?string $outcome = null,
        public ?string $ip = null,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param  array<array-key, mixed>  $values  Field => value; empty strings count as "not set".
     * @param  string  $errorPrefix  Prefix for the error keys, e.g. "filter." for query parameters.
     *
     * @throws ValidationException
     */
    public static function fromInput(array $values, ActorDirectory $actors, string $errorPrefix = ''): self
    {
        $input = [];
        $errors = [];
        foreach (self::FIELDS as $field) {
            $value = $values[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (! is_string($value)) {
                $errors[$errorPrefix.$field] = ['Must be a single value.'];

                continue;
            }
            $input[$field] = $value;
        }

        $from = self::timestamp($input, 'from', $errorPrefix, $errors);
        $to = self::timestamp($input, 'to', $errorPrefix, $errors);
        if ($from !== null && $to !== null && $to <= $from) {
            $errors[$errorPrefix.'to'] = ['Must be after the start of the range.'];
        }
        foreach (['actor', 'module', 'action', 'subject_type'] as $field) {
            if (isset($input[$field]) && strlen($input[$field]) > self::MAX_CODE) {
                $errors[$errorPrefix.$field] = ['Must be at most '.self::MAX_CODE.' characters.'];
            }
        }
        if (isset($input['subject_id']) && ! Ulid::isValid($input['subject_id'])) {
            $errors[$errorPrefix.'subject_id'] = ['Must be a ULID.'];
        }
        if (isset($input['outcome']) && AuditOutcome::tryFrom($input['outcome']) === null) {
            $errors[$errorPrefix.'outcome'] = ['Must be success, denied or failed.'];
        }
        if (isset($input['ip']) && filter_var($input['ip'], FILTER_VALIDATE_IP) === false) {
            $errors[$errorPrefix.'ip'] = ['Must be an IPv4 or IPv6 address.'];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $actorUlid = isset($input['actor']) ? $actors->ulidForUsername($input['actor']) : null;

        return new self(
            input: $input,
            from: $from,
            to: $to,
            actorUlid: $actorUlid,
            matchesNothing: isset($input['actor']) && $actorUlid === null,
            module: $input['module'] ?? null,
            action: $input['action'] ?? null,
            subjectType: $input['subject_type'] ?? null,
            subjectUlid: $input['subject_id'] ?? null,
            outcome: $input['outcome'] ?? null,
            ip: $input['ip'] ?? null,
        );
    }

    /**
     * An ISO 8601 timestamp with an offset. A space where the offset's "+" belongs (an unencoded "+" in a query
     * string) is read as "+".
     *
     * @param  array<string, string>  $input
     * @param  array<string, list<string>>  $errors
     */
    public static function timestamp(array $input, string $field, string $errorPrefix, array &$errors): ?\DateTimeImmutable
    {
        if (! isset($input[$field])) {
            return null;
        }
        $value = preg_replace('/ (\d{2}:\d{2})$/', '+$1', $input[$field]) ?? '';
        $parsed = null;
        if (preg_match(self::TIMESTAMP, $value) === 1) {
            [$year, $month, $day] = array_map(intval(...), explode('-', substr($value, 0, 10)));
            $hour = (int) substr($value, 11, 2);
            $minute = (int) substr($value, 14, 2);
            $second = strlen($value) > 17 && $value[16] === ':' ? (int) substr($value, 17, 2) : 0;
            if (checkdate($month, $day, $year) && $hour < 24 && $minute < 60 && $second < 60) {
                $parsed = new \DateTimeImmutable($value);
            }
        }
        if ($parsed === null) {
            $errors[$errorPrefix.$field] = ['Must be a date and time with an offset, e.g. 2026-11-30T00:00:00+08:00.'];
        }

        return $parsed;
    }
}
