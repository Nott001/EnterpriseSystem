<?php

declare(strict_types=1);

namespace Modules\Audit\Privacy;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Application\Privacy\SubjectRows;

/** Audit rows where the subject is the record, and the subject's own actions. Actor identity stays role-only. */
final readonly class AuditPersonalData implements PersonalDataProvider
{
    public function module(): string
    {
        return 'audit';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        $query = DB::table('aud_logs')->where(function ($q) use ($subject): void {
            if ($subject->employeeUlid !== null) {
                $q->orWhere(fn ($s) => $s->where('subject_type', 'employee')->where('subject_ulid', $subject->employeeUlid));
            }
            if ($subject->userUlid !== null) {
                $q->orWhere(fn ($s) => $s->where('subject_type', 'user')->where('subject_ulid', $subject->userUlid))
                    ->orWhere('actor_user_ulid', $subject->userUlid);
            }
        })->orderBy('occurred_at')->orderBy('id');

        $rows = $query->get(['occurred_at', 'actor_role', 'action', 'subject_type', 'outcome', 'ip', 'terminal_ulid', 'reason', 'changes'])
            ->map(static function (object $r): array {
                $row = (array) $r;
                $row['changes'] = is_string($row['changes'] ?? null)
                    ? (json_decode($row['changes'], true, 16, JSON_THROW_ON_ERROR) ?: [])
                    : $row['changes'];

                return $row;
            })->all();

        return new PersonalDataSet(json: ['audit_trail' => $rows], datasets: ['aud_logs' => SubjectRows::from($rows)]);
    }

    public function inventory(): array
    {
        return [
            new InventoryEntry('aud_logs', 'actor_role', 'internal', 'Attributing an action to a role', 'Legal obligation', 'audit.trail', ['audit.read']),
            new InventoryEntry('aud_logs', 'subject_type', 'internal', 'Finding a record\'s history', 'Legal obligation', 'audit.trail', ['audit.read']),
            new InventoryEntry('aud_logs', 'subject_ulid', 'internal', 'Finding a record\'s history', 'Legal obligation', 'audit.trail', ['audit.read']),
            new InventoryEntry('aud_logs', 'ip', 'internal', 'Security investigation', 'Legal obligation', 'audit.trail', ['audit.read']),
            new InventoryEntry('aud_logs', 'user_agent', 'internal', 'Security investigation', 'Legal obligation', 'audit.trail', ['audit.read']),
            new InventoryEntry('aud_logs', 'changes', 'pi', 'Proving what changed', 'Legal obligation', 'audit.trail', ['audit.read']),
            new InventoryEntry('aud_logs', 'reason', 'internal', 'Recording why an action was taken', 'Legal obligation', 'audit.trail', ['audit.read']),
        ];
    }
}
