<?php

declare(strict_types=1);

namespace Modules\Employees\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;

/** Row access for hr_employees and hr_employee_sequences. Timestamps come from the Clock (01b). */
final class EmployeeRepository
{
    public function __construct(private readonly Clock $clock) {}

    public function findByUlid(string $ulid): ?EmployeeRecord
    {
        return EmployeeRecord::query()->with(['department', 'position'])->where('ulid', $ulid)->first();
    }

    /** SELECT … FOR UPDATE; call inside a transaction. */
    public function lockForUpdate(int $id): ?EmployeeRecord
    {
        return EmployeeRecord::query()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * The next sequence number for a year, under a row lock held until the caller's transaction ends
     * (01b §4.6), so two registrations never share a number.
     */
    public function nextSequence(int $year): int
    {
        DB::table('hr_employee_sequences')->insertOrIgnore(['year' => $year, 'last_seq' => 0]);
        $last = (int) DB::table('hr_employee_sequences')->where('year', $year)->lockForUpdate()->value('last_seq');
        DB::table('hr_employee_sequences')->where('year', $year)->update(['last_seq' => $last + 1]);

        return $last + 1;
    }

    /** True when another employee already has this blind index in the column (sss_bidx or tin_bidx). */
    public function blindIndexTaken(string $column, string $index, ?int $exceptId = null): bool
    {
        return EmployeeRecord::query()
            ->where($column, $index)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * Inserts or updates with optimistic locking: an update matches `version` and bumps it. Returns false when
     * the row changed since it was read (the caller answers 412).
     */
    public function save(EmployeeRecord $employee): bool
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        if (! $employee->exists) {
            $employee->version = 1;
            $employee->created_at = $now;
            $employee->updated_at = $now;
            $employee->save();

            return true;
        }

        $dirty = $employee->getDirty();
        if ($dirty === []) {
            return true;
        }
        $expected = $employee->version;
        $dirty['version'] = $expected + 1;
        $dirty['updated_at'] = $now;
        $updated = EmployeeRecord::query()->whereKey($employee->id)->where('version', $expected)->update($dirty);
        if ($updated !== 1) {
            return false;
        }
        $employee->forceFill(['version' => $expected + 1, 'updated_at' => $now])->syncOriginal();

        return true;
    }
}
