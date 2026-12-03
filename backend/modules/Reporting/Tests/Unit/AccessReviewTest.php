<?php

declare(strict_types=1);

use Modules\Reporting\Domain\AccessReview;
use Modules\Reporting\Domain\AccessReviewSignedOff;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

pest()->group('control:AC-07');

// Spec 11 §3.4, ADR 035 items 17 and 18.

function openReview(): AccessReview
{
    return new AccessReview(AccessReview::IN_PROGRESS, [
        'U1' => ['decision' => 'pending', 'comment' => null, 'decided_by' => null],
        'U2' => ['decision' => 'pending', 'comment' => null, 'decided_by' => null],
    ]);
}

it('flags active accounts linked to separated or missing employees', function (): void {
    expect(AccessReview::flags('active', 'E1', 'separated'))->toBe(['separated_employee'])
        ->and(AccessReview::flags('active', 'E1', null))->toBe(['missing_employee'])
        ->and(AccessReview::flags('active', 'E1', 'active'))->toBe([])
        ->and(AccessReview::flags('disabled', 'E1', 'separated'))->toBe([])
        ->and(AccessReview::flags('active', null, null))->toBe([]);
});

it('records decisions and refuses the bad ones', function (string $user, string $decision, ?string $comment, string $code): void {
    expect(fn () => openReview()->decide([['user_id' => $user, 'decision' => $decision, 'comment' => $comment]], 'U1'))
        ->toThrow(fn (DomainRuleViolation $e) => expect($e->errorCode())->toBe($code));
})->with([
    'own account' => ['U1', 'keep', null, 'ACCESS_REVIEW_SELF_DECISION'],
    'change without comment' => ['U2', 'change', '  ', 'ACCESS_REVIEW_COMMENT_REQUIRED'],
    'disable without comment' => ['U2', 'disable', null, 'ACCESS_REVIEW_COMMENT_REQUIRED'],
    'unknown user' => ['U9', 'keep', null, 'ACCESS_REVIEW_ITEM_NOT_FOUND'],
]);

it('signs off only when every item is decided, and never changes afterwards', function (): void {
    $review = openReview();
    expect($review->decide([['user_id' => 'U2', 'decision' => 'disable', 'comment' => 'Left the company']], 'U1'))
        ->toBe(['U2' => ['decision' => 'disable', 'comment' => 'Left the company', 'decided_by' => 'U1']]);
    expect(fn () => $review->signOff())->toThrow(DomainRuleViolation::class, '1 still pending');

    $closed = new AccessReview(AccessReview::SIGNED_OFF, ['U2' => ['decision' => 'keep', 'comment' => null, 'decided_by' => 'U1']]);
    expect(fn () => $closed->decide([['user_id' => 'U2', 'decision' => 'keep', 'comment' => null]], 'U1'))->toThrow(AccessReviewSignedOff::class)
        ->and(fn () => $closed->signOff())->toThrow(AccessReviewSignedOff::class);
});
