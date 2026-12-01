<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

interface AuditTrailQuery
{
    /**
     * Rows where the user is the actor or the subject, newest first.
     *
     * @param  list<string>  $actions
     * @return list<AuditEntry>
     */
    public function recentForUser(string $userUlid, array $actions, int $limit): array;

    /**
     * Rows about one subject (e.g. 'employee' + its ULID), newest first, at most $limit (capped at 100).
     *
     * @return list<SubjectHistoryEntry>
     */
    public function forSubject(string $subjectType, string $subjectUlid, int $limit): array;
}
