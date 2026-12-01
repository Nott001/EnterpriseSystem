<?php

declare(strict_types=1);

namespace Modules\Employees\Application\Organisation;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\PositionRecord;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Departments and positions (spec 07 §3, ADR 028 item 10): no delete; deactivation is allowed while in use and
 * only stops new assignments. 01b gives these tables no version column, so updates are conditional on the
 * updated_at the caller read (its ETag).
 */
final readonly class OrganisationUnits
{
    public function __construct(
        private TransactionManager $transactions,
        private AuditLogger $audit,
        private Clock $clock,
        private UlidGenerator $ulids,
    ) {}

    /** @param array{code: string, name: string, active?: bool} $input */
    public function createDepartment(array $input): DepartmentRecord
    {
        return $this->transactions->run(function () use ($input): DepartmentRecord {
            $department = new DepartmentRecord;
            $department->ulid = $this->ulids->generate()->value;
            $department->code = $input['code'];
            $department->name = trim($input['name']);
            $department->active = $input['active'] ?? true;
            $this->insert($department, 'department');
            $this->audit->record('department.created', new AuditSubject('department', $department->ulid), [], self::snapshot($department, ['code', 'name', 'active']));

            return $department;
        });
    }

    /** @param array{name?: string, active?: bool} $input */
    public function updateDepartment(DepartmentRecord $department, string $readUpdatedAt, array $input): DepartmentRecord
    {
        return $this->transactions->run(function () use ($department, $readUpdatedAt, $input): DepartmentRecord {
            $before = self::snapshot($department, ['name', 'active']);
            if (array_key_exists('name', $input)) {
                $department->name = trim($input['name']);
            }
            if (array_key_exists('active', $input)) {
                $department->active = $input['active'];
            }
            $this->conditionalUpdate($department, $readUpdatedAt, 'department', $before);

            return $department;
        });
    }

    /** @param array{code: string, title: string, department_id?: string|null, active?: bool} $input */
    public function createPosition(array $input): PositionRecord
    {
        return $this->transactions->run(function () use ($input): PositionRecord {
            $position = new PositionRecord;
            $position->ulid = $this->ulids->generate()->value;
            $position->code = $input['code'];
            $position->title = trim($input['title']);
            $position->department_id = self::activeDepartmentId($input['department_id'] ?? null);
            $position->active = $input['active'] ?? true;
            $this->insert($position, 'position');
            $this->audit->record('position.created', new AuditSubject('position', $position->ulid), [], self::positionSnapshot($position));

            return $position;
        });
    }

    /** @param array{title?: string, department_id?: string|null, active?: bool} $input */
    public function updatePosition(PositionRecord $position, string $readUpdatedAt, array $input): PositionRecord
    {
        return $this->transactions->run(function () use ($position, $readUpdatedAt, $input): PositionRecord {
            $before = self::positionSnapshot($position);
            if (array_key_exists('title', $input)) {
                $position->title = trim($input['title']);
            }
            if (array_key_exists('department_id', $input)) {
                $current = $position->department_id;
                $next = $input['department_id'] === null ? null : DepartmentRecord::query()->where('ulid', $input['department_id'])->value('id');
                if ($next !== $current) {
                    $position->department_id = self::activeDepartmentId($input['department_id']);
                    // ADR 028 item 10: an employee's position must belong to their department.
                    if ($position->department_id !== null && EmployeeRecord::query()->where('position_id', $position->id)->where('department_id', '!=', $position->department_id)->exists()) {
                        throw self::fieldError('department_id', 'Employees in another department hold this position. Move them first.');
                    }
                }
            }
            if (array_key_exists('active', $input)) {
                $position->active = $input['active'];
            }
            $this->conditionalUpdate($position, $readUpdatedAt, 'position', $before);

            return $position;
        });
    }

    private function insert(DepartmentRecord|PositionRecord $unit, string $type): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $unit->created_at = $now;
        $unit->updated_at = $now;
        try {
            $unit->save();
        } catch (UniqueConstraintViolationException) {
            throw new Conflict('CONFLICT', "Another {$type} already uses this code.", ['errors' => ['code' => ["Another {$type} already uses this code."]]]);
        }
    }

    /** @param array<string, mixed> $before */
    private function conditionalUpdate(DepartmentRecord|PositionRecord $unit, string $readUpdatedAt, string $type, array $before): void
    {
        $dirty = $unit->getDirty();
        if ($dirty === []) {
            return;
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $dirty['updated_at'] = $now;
        $updated = $unit->newQuery()->whereKey($unit->getKey())->where('updated_at', $readUpdatedAt)->update($dirty);
        if ($updated !== 1) {
            throw new PreconditionFailed;
        }
        $unit->forceFill(['updated_at' => $now])->syncOriginal();

        $after = $type === 'position' ? self::positionSnapshot($unit) : self::snapshot($unit, ['name', 'active']);
        $keys = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
        $this->audit->record(
            "{$type}.updated",
            new AuditSubject($type, (string) $unit->getAttribute('ulid')),
            array_intersect_key($before, array_flip($keys)),
            array_intersect_key($after, array_flip($keys)),
        );
    }

    private static function activeDepartmentId(?string $ulid): ?int
    {
        if ($ulid === null) {
            return null;
        }
        $department = DepartmentRecord::query()->where('ulid', $ulid)->first();
        if ($department === null || ! $department->active) {
            throw self::fieldError('department_id', 'Choose an active department.');
        }

        return $department->id;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private static function snapshot(Model $unit, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = $unit->getAttribute($field);
            $values[$field] = $field === 'active' ? (bool) $value : $value;
        }

        return $values;
    }

    /** @return array<string, mixed> */
    private static function positionSnapshot(Model $position): array
    {
        $departmentId = $position->getAttribute('department_id');

        return self::snapshot($position, ['code', 'title', 'active']) + [
            'department_id' => $departmentId === null ? null : DepartmentRecord::query()->whereKey($departmentId)->value('ulid'),
        ];
    }

    private static function fieldError(string $field, string $message): DomainRuleViolation
    {
        return new DomainRuleViolation('VALIDATION_FAILED', '1 field needs attention.', ['errors' => [$field => [$message]]]);
    }
}
