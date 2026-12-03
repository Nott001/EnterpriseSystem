<?php

declare(strict_types=1);

namespace Modules\Reporting\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * The rules of an access review (spec 11 §3.4, ADR 035 items 17 and 18). Items are keyed by user ULID. A signed-off
 * review is immutable: every change throws, whatever the caller checked first.
 */
final class AccessReview
{
    public const IN_PROGRESS = 'in_progress';

    public const SIGNED_OFF = 'signed_off';

    public const DECISIONS = ['keep', 'change', 'disable'];

    public const MAX_DECISIONS_PER_CALL = 100;

    /** @param array<string, array{decision: string, comment: ?string, decided_by: ?string}> $items */
    public function __construct(public readonly string $status, private array $items) {}

    /**
     * Flags for one snapshot row: an active account linked to a separated employee, or to an employee who no
     * longer exists (anonymized or removed).
     *
     * @return list<string>
     */
    public static function flags(string $accountStatus, ?string $employeeUlid, ?string $employeeStatus): array
    {
        if ($accountStatus !== 'active' || $employeeUlid === null) {
            return [];
        }

        return match ($employeeStatus) {
            null => ['missing_employee'],
            'separated' => ['separated_employee'],
            default => [],
        };
    }

    /**
     * Applies decisions by $deciderUlid and returns the items that changed.
     *
     * @param  list<array{user_id: string, decision: string, comment: ?string}>  $decisions
     * @return array<string, array{decision: string, comment: ?string, decided_by: string}>
     *
     * @throws DomainRuleViolation
     */
    public function decide(array $decisions, string $deciderUlid): array
    {
        $this->assertOpen();
        if ($decisions === [] || count($decisions) > self::MAX_DECISIONS_PER_CALL) {
            throw new DomainRuleViolation('ACCESS_REVIEW_TOO_MANY_ITEMS', 'Send between 1 and 100 decisions at a time.');
        }
        $changed = [];
        foreach ($decisions as $d) {
            if (! isset($this->items[$d['user_id']])) {
                throw new DomainRuleViolation('ACCESS_REVIEW_ITEM_NOT_FOUND', 'One of the users is not in this review.', ['user_id' => $d['user_id']]);
            }
            if ($d['user_id'] === $deciderUlid) {
                throw new DomainRuleViolation('ACCESS_REVIEW_SELF_DECISION', 'Another reviewer must decide on your own account.', ['user_id' => $d['user_id']]);
            }
            if (! in_array($d['decision'], self::DECISIONS, true)) {
                throw new DomainRuleViolation('ACCESS_REVIEW_INVALID_DECISION', 'A decision is keep, change or disable.', ['user_id' => $d['user_id']]);
            }
            $comment = $d['comment'] === null ? null : trim($d['comment']);
            if ($d['decision'] !== 'keep' && ($comment === null || $comment === '')) {
                throw new DomainRuleViolation('ACCESS_REVIEW_COMMENT_REQUIRED', 'Change and Disable need a comment.', ['user_id' => $d['user_id']]);
            }
            $item = ['decision' => $d['decision'], 'comment' => $comment === '' ? null : $comment, 'decided_by' => $deciderUlid];
            $this->items[$d['user_id']] = $item;
            $changed[$d['user_id']] = $item;
        }

        return $changed;
    }

    /** @throws DomainRuleViolation ACCESS_REVIEW_INCOMPLETE */
    public function signOff(): void
    {
        $this->assertOpen();
        $pending = count(array_filter($this->items, fn (array $i) => $i['decision'] === 'pending'));
        if ($pending > 0) {
            throw new DomainRuleViolation('ACCESS_REVIEW_INCOMPLETE', "Decide every user before signing off; {$pending} still pending.", ['pending' => $pending]);
        }
    }

    private function assertOpen(): void
    {
        if ($this->status !== self::IN_PROGRESS) {
            throw new AccessReviewSignedOff;
        }
    }
}
