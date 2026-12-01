<?php

declare(strict_types=1);

namespace Modules\Employees\Application\Employees;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Contracts\Events\EmployeeArchived;
use Modules\Employees\Contracts\Events\EmployeeRegistered;
use Modules\Employees\Contracts\Events\EmployeeUpdated;
use Modules\Employees\Domain\EmployeeNumberPattern;
use Modules\Employees\Domain\GovernmentId;
use Modules\Employees\Domain\GovernmentIdKind;
use Modules\Employees\Domain\HireAge;
use Modules\Employees\Domain\InvalidGovernmentId;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRepository;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;
use Modules\Employees\Infrastructure\Persistence\PositionRecord;
use Modules\Identity\Contracts\UserAccounts;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\DomainEvent;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Employee records (spec 07 §2, ADR 028): register, update, reveal, archive and reinstate. Each runs in one
 * transaction, audits with before/after (PI and SPI redacted by the Audit module), and publishes its event after
 * the commit.
 */
final class EmployeeRegistry
{
    /** Non-sensitive fields written straight to their column. */
    public const PLAIN = [
        'first_name', 'middle_name', 'surname', 'suffix', 'sex', 'city', 'province', 'zip_code',
        'employment_status', 'date_hired', 'basic_rate_centavos', 'honorarium_rate_centavos', 'other_rate_centavos',
        'default_basic_hours_x100', 'payroll_group', 'bank_name',
    ];

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeeSensitiveData $sensitive,
        private readonly TransactionManager $transactions,
        private readonly AuditLogger $audit,
        private readonly EventBus $events,
        private readonly UserAccounts $accounts,
        private readonly SettingsReader $settings,
        private readonly Clock $clock,
        private readonly UlidGenerator $ulids,
    ) {}

    /** @param array<string, mixed> $input Validated by RegisterEmployeeRequest. */
    public function register(array $input, string $actorUlid): EmployeeRecord
    {
        try {
            $employee = $this->registerInTransaction($input, $actorUlid);
        } catch (\PDOException $e) {
            // Another registration held the year's sequence row past innodb_lock_wait_timeout (MySQL 1205).
            // Laravel rethrows it from the transaction as a DeadlockException wrapping the QueryException.
            if (self::isLockWaitTimeout($e)) {
                throw new Conflict('CONCURRENT_UPDATE', 'Another registration is in progress. Try again in a moment.');
            }
            throw $e;
        }

        return $this->employees->findByUlid($employee->ulid) ?? $employee;
    }

    /** @param array<string, mixed> $input */
    private function registerInTransaction(array $input, string $actorUlid): EmployeeRecord
    {
        return $this->transactions->run(function () use ($input, $actorUlid): EmployeeRecord {
            $employee = new EmployeeRecord;
            $employee->ulid = $this->ulids->generate()->value;
            $employee->status = EmployeeRecord::STATUS_ACTIVE;
            $employee->created_by = $actorUlid;
            $employee->payroll_group = 'SEMI_MONTHLY';
            foreach (['basic_rate_centavos', 'honorarium_rate_centavos', 'other_rate_centavos', 'default_basic_hours_x100', 'dependents'] as $zero) {
                $employee->setAttribute($zero, 0);
            }

            $after = $this->apply($employee, $input, []);
            $employee->employee_no = $this->nextNumber();
            $after = ['employee_no' => $employee->employee_no] + $after;
            $this->persist($employee);

            $this->audit->record('employee.created', $this->subject($employee), [], $after);
            $this->afterCommit(new EmployeeRegistered($this->ulids->generate(), $this->clock->now(), $employee->ulid));

            return $employee;
        });
    }

    /** @param array<string, mixed> $input Validated by UpdateEmployeeRequest; absent keys are unchanged. */
    public function update(EmployeeRecord $target, int $expectedVersion, array $input): EmployeeRecord
    {
        $this->transactions->run(function () use ($target, $expectedVersion, $input): void {
            $employee = $this->lock($target);
            if ($employee->version !== $expectedVersion) {
                throw new PreconditionFailed;
            }
            $before = $this->snapshot($employee);
            $this->apply($employee, $input, $before);
            $after = $this->snapshot($employee);
            [$changedBefore, $changedAfter] = self::changed($before, $after);
            if ($changedAfter === []) {
                return;
            }
            $this->persist($employee);

            $this->audit->record('employee.updated', $this->subject($employee), $changedBefore, $changedAfter);
            $this->afterCommit(new EmployeeUpdated($this->ulids->generate(), $this->clock->now(), $employee->ulid));
        });

        return $this->reload($target);
    }

    /**
     * Plaintext of the requested sensitive fields, if the caller may reveal every one of them (ADR 028 item 3).
     * Audited with the field names only.
     *
     * @param  list<string>  $fields
     * @param  list<string>  $revealable
     * @return array<string, string|int|null>
     */
    public function reveal(EmployeeRecord $employee, array $fields, array $revealable): array
    {
        $fields = array_values(array_unique($fields));
        $refused = array_values(array_diff($fields, $revealable));
        if ($refused !== []) {
            throw new Forbidden('FORBIDDEN', "You don't have permission to see these fields.", ['fields' => $refused]);
        }

        $plain = $this->sensitive->read($employee);
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = EmployeeSensitiveData::display($field, $plain[$field] ?? null);
        }
        $this->audit->record('employee.sensitive_revealed', $this->subject($employee), [], ['fields' => $fields]);

        return $values;
    }

    /**
     * OPS-03: separation and the linked account's disablement commit together, or neither does (ADR 028 item 8).
     */
    public function archive(EmployeeRecord $target, string $dateSeparated, string $reason): EmployeeRecord
    {
        $this->transactions->run(function () use ($target, $dateSeparated, $reason): void {
            $employee = $this->lock($target);
            if ($employee->status !== EmployeeRecord::STATUS_ACTIVE) {
                throw new Conflict('EMPLOYEE_ALREADY_SEPARATED', 'This employee is already separated.');
            }
            if ($dateSeparated < $employee->date_hired) {
                throw self::fieldError('date_separated', 'The separation date can\'t be before the hire date.');
            }
            if ($dateSeparated > $this->today()) {
                throw self::fieldError('date_separated', 'The separation date can\'t be in the future.');
            }

            $before = ['status' => $employee->status, 'date_separated' => null, 'separation_reason' => null];
            $employee->status = EmployeeRecord::STATUS_SEPARATED;
            $employee->date_separated = $dateSeparated;
            $employee->separation_reason = $reason;
            $this->persist($employee);

            $this->accounts->disableForEmployee($employee->ulid, 'Employee separated: '.$reason);
            $this->audit->record(
                'employee.archived',
                $this->subject($employee),
                $before,
                ['status' => $employee->status, 'date_separated' => $dateSeparated, 'separation_reason' => $reason],
                $reason,
            );
            $this->afterCommit(new EmployeeArchived($this->ulids->generate(), $this->clock->now(), $employee->ulid));
        });

        return $this->reload($target);
    }

    /** ADR 028 item 7: clears the separation and keeps the number; a linked account stays disabled. */
    public function reinstate(EmployeeRecord $target, string $reason): EmployeeRecord
    {
        $this->transactions->run(function () use ($target, $reason): void {
            $employee = $this->lock($target);
            if ($employee->status !== EmployeeRecord::STATUS_SEPARATED) {
                throw new Conflict('EMPLOYEE_NOT_SEPARATED', 'Only a separated employee can be reinstated.');
            }

            $before = ['status' => $employee->status, 'date_separated' => $employee->date_separated, 'separation_reason' => $employee->separation_reason];
            $employee->status = EmployeeRecord::STATUS_ACTIVE;
            $employee->date_separated = null;
            $employee->separation_reason = null;
            $this->persist($employee);

            $this->audit->record(
                'employee.reinstated',
                $this->subject($employee),
                $before,
                ['status' => $employee->status, 'date_separated' => null, 'separation_reason' => null],
                $reason,
            );
            $this->afterCommit(new EmployeeUpdated($this->ulids->generate(), $this->clock->now(), $employee->ulid));
        });

        return $this->reload($target);
    }

    /**
     * Applies validated input and checks the business rules that span fields. Returns the snapshot of what was
     * set (used as the audit "after" on create).
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $before
     * @return array<string, mixed>
     */
    private function apply(EmployeeRecord $employee, array $input, array $before): array
    {
        $errors = [];
        foreach (self::PLAIN as $field) {
            if (array_key_exists($field, $input)) {
                $employee->setAttribute($field, $input[$field]);
            }
        }

        // Department and position: active for a new assignment, and a position's department must match.
        $departmentUlid = array_key_exists('department_id', $input) ? (string) $input['department_id'] : null;
        $positionUlid = array_key_exists('position_id', $input) ? (string) $input['position_id'] : null;
        if ($departmentUlid !== null) {
            $department = DepartmentRecord::query()->where('ulid', $departmentUlid)->first();
            if ($department === null || (! $department->active && $department->id !== ($employee->department_id ?? null))) {
                $errors['department_id'][] = 'Choose an active department.';
            } else {
                $employee->department_id = $department->id;
            }
        }
        if ($positionUlid !== null) {
            $position = PositionRecord::query()->where('ulid', $positionUlid)->first();
            if ($position === null || (! $position->active && $position->id !== ($employee->position_id ?? null))) {
                $errors['position_id'][] = 'Choose an active position.';
            } else {
                $employee->position_id = $position->id;
            }
        }
        if (! isset($errors['department_id']) && ! isset($errors['position_id']) && $employee->position_id !== null) {
            $positionDepartment = PositionRecord::query()->whereKey($employee->position_id)->value('department_id');
            if ($positionDepartment !== null && (int) $positionDepartment !== $employee->department_id) {
                $errors['position_id'][] = 'This position belongs to another department.';
            }
        }

        // Sensitive fields, with government IDs validated and checked for duplicates.
        $sensitive = [];
        foreach (EmployeeFields::SENSITIVE as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field];
            $kind = GovernmentIdKind::tryFrom($field);
            if ($kind !== null && $value !== null && $value !== '') {
                try {
                    $value = GovernmentId::fromInput($kind, (string) $value);
                } catch (InvalidGovernmentId $e) {
                    $errors[$field][] = $e->getMessage();

                    continue;
                }
            }
            if ($field === 'bank_account' && is_string($value)) {
                $value = str_replace([' ', '-'], '', $value);
            }
            $sensitive[$field] = $value === '' ? null : $value;
        }
        if ($errors !== []) {
            throw self::fieldErrors($errors);
        }
        foreach (['sss' => 'sss_bidx', 'tin' => 'tin_bidx'] as $field => $column) {
            $id = $sensitive[$field] ?? null;
            if ($id instanceof GovernmentId && $this->employees->blindIndexTaken($column, $this->sensitive->blindIndex($id), $employee->exists ? $employee->id : null)) {
                throw self::duplicate($field);
            }
        }
        $this->sensitive->write($employee, $sensitive);

        // Age on the hire date (setting employees.min_hire_age, default 18).
        $plain = $this->sensitive->read($employee);
        $birthdate = $plain['birthdate'] ?? null;
        $touchesAge = array_key_exists('birthdate', $input) || array_key_exists('date_hired', $input);
        if ($touchesAge && is_string($birthdate) && is_string($employee->date_hired)) {
            $minimum = (int) $this->settings->get('employees', 'min_hire_age');
            if (! HireAge::isOldEnough(new \DateTimeImmutable($birthdate), new \DateTimeImmutable($employee->date_hired), $minimum)) {
                throw new DomainRuleViolation(
                    'EMPLOYEE_UNDERAGE',
                    "The employee must be at least {$minimum} on the hire date.",
                    ['errors' => ['birthdate' => ["The employee must be at least {$minimum} on the hire date."]]],
                );
            }
        }
        if ($employee->date_separated !== null && $employee->date_hired > $employee->date_separated) {
            throw self::fieldError('date_hired', 'The hire date can\'t be after the separation date.');
        }

        return $before === [] ? $this->snapshot($employee) : [];
    }

    /** @return array<string, mixed> Every field, plaintext; the audit logger redacts PI and SPI. */
    private function snapshot(EmployeeRecord $employee): array
    {
        $snapshot = [];
        foreach (self::PLAIN as $field) {
            $snapshot[$field] = $employee->getAttribute($field);
        }
        $snapshot['department_id'] = $employee->department_id === null ? null : DepartmentRecord::query()->whereKey($employee->department_id)->value('ulid');
        $snapshot['position_id'] = $employee->position_id === null ? null : PositionRecord::query()->whereKey($employee->position_id)->value('ulid');

        return $snapshot + $this->sensitive->read($employee);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private static function changed(array $before, array $after): array
    {
        $keys = array_keys(array_filter($after, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));

        return [array_intersect_key($before, array_flip($keys)), array_intersect_key($after, array_flip($keys))];
    }

    private function nextNumber(): string
    {
        $timezone = new \DateTimeZone((string) $this->settings->get('regional', 'timezone'));
        $year = (int) $this->clock->now()->setTimezone($timezone)->format('Y');
        $pattern = EmployeeNumberPattern::parse((string) $this->settings->get('employees', 'number_pattern'));

        try {
            return $pattern->render($year, $this->employees->nextSequence($year));
        } catch (\OverflowException $e) {
            throw new DomainRuleViolation('EMPLOYEE_NUMBER_OVERFLOW', $e->getMessage());
        }
    }

    private function persist(EmployeeRecord $employee): void
    {
        try {
            if (! $this->employees->save($employee)) {
                throw new PreconditionFailed;
            }
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent registration took the same SSS or TIN between the check and the insert.
            throw self::duplicate(str_contains($e->getMessage(), 'sss_bidx') ? 'sss' : 'tin');
        }
    }

    private function lock(EmployeeRecord $target): EmployeeRecord
    {
        return $this->employees->lockForUpdate($target->id) ?? throw new NotFound;
    }

    private function reload(EmployeeRecord $target): EmployeeRecord
    {
        return $this->employees->findByUlid($target->ulid) ?? throw new NotFound;
    }

    private function today(): string
    {
        $timezone = new \DateTimeZone((string) $this->settings->get('regional', 'timezone'));

        return $this->clock->now()->setTimezone($timezone)->format('Y-m-d');
    }

    private function subject(EmployeeRecord $employee): AuditSubject
    {
        return new AuditSubject(EmployeeFields::SUBJECT, $employee->ulid);
    }

    private function afterCommit(DomainEvent $event): void
    {
        $this->transactions->afterCommit(fn () => $this->events->publish($event));
    }

    private static function isLockWaitTimeout(\Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException && (int) ($e->errorInfo[1] ?? 0) === 1205) {
                return true;
            }
        }

        return false;
    }

    private static function duplicate(string $field): Conflict
    {
        $label = $field === 'sss' ? 'SSS number' : 'TIN';

        // The message never says who has it (spec 07 §2).
        return new Conflict('EMPLOYEE_DUPLICATE_GOV_ID', "Another employee already has this {$label}.", ['errors' => [$field => ["Another employee already has this {$label}."]]]);
    }

    private static function fieldError(string $field, string $message): DomainRuleViolation
    {
        return self::fieldErrors([$field => [$message]]);
    }

    /** @param array<string, list<string>> $errors */
    private static function fieldErrors(array $errors): DomainRuleViolation
    {
        $code = array_intersect(array_keys($errors), ['sss', 'tin', 'philhealth', 'pagibig']) !== [] ? 'EMPLOYEE_INVALID_GOV_ID' : 'VALIDATION_FAILED';
        $count = count($errors);

        return new DomainRuleViolation($code, $count === 1 ? '1 field needs attention.' : "{$count} fields need attention.", ['errors' => $errors]);
    }
}
