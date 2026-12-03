<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Modules\Reporting\Application\AccessReviews\AccessReviews;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;

/** `access.review`: one review's items as auditor evidence (spec 11 §3.4, ADR 035 item 18; audit.read). */
final readonly class AccessReviewExport implements ExportDefinition
{
    private const COLUMNS = ['review_id', 'review_status', 'signed_off_by', 'signed_off_at', 'user_id', 'username', 'display_name', 'account_status', 'roles',
        'permission_count', 'privileged', 'mfa_enrolled', 'last_login_at', 'last_role_change_at', 'employee_id', 'employee_status', 'flags',
        'decision', 'comment', 'decided_by', 'decided_at'];

    public function __construct(private AccessReviews $reviews) {}

    public function key(): string
    {
        return 'access.review';
    }

    public function permissions(): array
    {
        return ['audit.read'];
    }

    public function normalize(array $params): array
    {
        $id = $params['review_id'] ?? null;
        if (! is_string($id) || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $id) !== 1) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'params.review_id is required and must be a ULID.', ['parameter' => 'params.review_id']);
        }
        $this->reviews->versionOf($id); // 404 when it doesn't exist

        return ['review_id' => $id];
    }

    public function columns(): array
    {
        return self::COLUMNS;
    }

    public function defaultColumns(): array
    {
        return self::COLUMNS;
    }

    public function revealPermissions(string $column): array
    {
        return [];
    }

    public function count(array $params, ExportScope $scope): int
    {
        return count($this->reviews->show((string) $params['review_id'])['items']);
    }

    public function each(array $params, ExportScope $scope, array $columns, callable $onRow): void
    {
        $shown = $this->reviews->show((string) $params['review_id']);
        $r = $shown['review'];
        foreach ($shown['items'] as $item) {
            $s = $item['snapshot'];
            $onRow([
                'review_id' => $r['id'], 'review_status' => $r['status'], 'signed_off_by' => $r['signed_off_by'], 'signed_off_at' => $r['signed_off_at'],
                'user_id' => $item['user_id'], 'username' => $s['username'] ?? null, 'display_name' => $s['display_name'] ?? null,
                'account_status' => $s['status'] ?? null, 'roles' => $s['roles'] ?? [], 'permission_count' => $s['permission_count'] ?? null,
                'privileged' => $s['privileged'] ?? null, 'mfa_enrolled' => $s['mfa_enrolled'] ?? null, 'last_login_at' => $s['last_login_at'] ?? null,
                'last_role_change_at' => $s['last_role_change_at'] ?? null, 'employee_id' => $s['employee_ulid'] ?? null,
                'employee_status' => $s['employee_status'] ?? null, 'flags' => $item['flags'], 'decision' => $item['decision'],
                'comment' => $item['comment'], 'decided_by' => $item['decided_by'], 'decided_at' => $item['decided_at'],
            ]);
        }
    }
}
