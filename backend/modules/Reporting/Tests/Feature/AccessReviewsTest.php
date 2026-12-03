<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Tests\Feature\Support\EmployeeFixtures;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:AC-07');

// Spec 11 §3.4 and §6 (audit.read), AC-05 and AC-07, ADR 035 items 17 and 18.

beforeEach(function (): void {
    $this->reviewer = $this->makeUser(['AUDITOR'], ['display_name' => 'Aud One']);
    $this->other = $this->makeUser(['AUDITOR'], ['display_name' => 'Aud Two']);
    $this->leaver = $this->makeUser(['CASHIER'], ['display_name' => 'Leaver']);
    $employee = EmployeeFixtures::employee();
    DB::table('hr_employees')->where('ulid', $employee->ulid)->update(['status' => 'separated', 'date_separated' => '2026-11-01']);
    DB::table('iam_users')->where('id', $this->leaver->id)->update(['employee_ulid' => $employee->ulid]);
    $this->signInExisting($this->reviewer);
});

/** @return array{0: string, 1: string} [id, etag] */
function startReview(object $test): array
{
    $r = $test->postJson('/api/v1/reports/access-reviews')->assertCreated();

    return [$r->json('data.id'), (string) $r->headers->get('ETag')];
}

it('snapshots every user, flags a separated employee\'s active account, and allows one review at a time', function (): void {
    $this->getJson('/api/v1/reports/access-reviews')->assertOk()->assertJsonPath('meta.due', true);
    [$id] = startReview($this);
    $items = collect($this->getJson("/api/v1/reports/access-reviews/{$id}")->assertOk()->json('data.items'))->keyBy('user_id');

    expect($items)->toHaveKeys([$this->reviewer->ulid, $this->other->ulid, $this->leaver->ulid])
        ->and($items[$this->leaver->ulid]['flags'])->toBe(['separated_employee'])
        ->and($items[$this->leaver->ulid]['snapshot']['roles'])->toBe(['CASHIER'])
        ->and($items[$this->other->ulid]['flags'])->toBe([])
        ->and($items->pluck('decision')->unique()->all())->toBe(['pending']);
    $this->postJson('/api/v1/reports/access-reviews')->assertStatus(409)->assertJsonPath('code', 'ACCESS_REVIEW_IN_PROGRESS');
    expect(DB::table('aud_logs')->where('action', 'access_review.started')->count())->toBe(1);
});

it('needs If-Match, refuses a stale one, a self-decision and a missing comment', function (): void {
    [$id, $etag] = startReview($this);
    $body = ['items' => [['user_id' => $this->leaver->ulid, 'decision' => 'disable', 'comment' => 'Separated 1 Nov']]];

    $this->patchJson("/api/v1/reports/access-reviews/{$id}", $body)->assertStatus(428);
    $fresh = $this->patchJson("/api/v1/reports/access-reviews/{$id}", $body, ['If-Match' => $etag])->assertOk()
        ->assertJsonPath('data.pending_count', 2)->headers->get('ETag');
    $this->patchJson("/api/v1/reports/access-reviews/{$id}", $body, ['If-Match' => $etag])->assertStatus(412);

    $this->patchJson("/api/v1/reports/access-reviews/{$id}", ['items' => [['user_id' => $this->reviewer->ulid, 'decision' => 'keep']]], ['If-Match' => $fresh])
        ->assertStatus(422)->assertJsonPath('code', 'ACCESS_REVIEW_SELF_DECISION');
    $this->patchJson("/api/v1/reports/access-reviews/{$id}", ['items' => [['user_id' => $this->other->ulid, 'decision' => 'change']]], ['If-Match' => $fresh])
        ->assertStatus(422)->assertJsonPath('code', 'ACCESS_REVIEW_COMMENT_REQUIRED');
    expect(DB::table('rpt_access_review_items')->where('decision', '<>', 'pending')->count())->toBe(1);
});

it('signs off with re-authentication once every user is decided, then never changes', function (): void {
    [$id, $etag] = startReview($this);
    $others = collect($this->getJson("/api/v1/reports/access-reviews/{$id}")->json('data.items'))->pluck('user_id')->reject(fn ($u) => $u === $this->reviewer->ulid)->values();
    $etag = $this->patchJson("/api/v1/reports/access-reviews/{$id}", ['items' => $others->map(fn ($u) => ['user_id' => $u, 'decision' => 'keep'])->all()], ['If-Match' => $etag])
        ->assertOk()->headers->get('ETag');

    $this->satisfyReauth();
    $this->postJson("/api/v1/reports/access-reviews/{$id}/sign-off", [], ['If-Match' => $etag])->assertStatus(422)->assertJsonPath('code', 'ACCESS_REVIEW_INCOMPLETE');

    // The reviewer's own item is decided by another audit.read holder (AC-05).
    $this->flushSession();
    $this->signInExisting($this->other);
    $etag = $this->patchJson("/api/v1/reports/access-reviews/{$id}", ['items' => [['user_id' => $this->reviewer->ulid, 'decision' => 'keep']]], ['If-Match' => $etag])
        ->assertOk()->headers->get('ETag');
    $this->postJson("/api/v1/reports/access-reviews/{$id}/sign-off", [], ['If-Match' => $etag])->assertStatus(401);
    $this->satisfyReauth();
    $etag = $this->postJson("/api/v1/reports/access-reviews/{$id}/sign-off", [], ['If-Match' => $etag])->assertOk()
        ->assertJsonPath('data.status', 'signed_off')->assertJsonPath('data.signed_off_by', $this->other->ulid)->headers->get('ETag');

    $before = DB::table('rpt_access_review_items')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    $this->patchJson("/api/v1/reports/access-reviews/{$id}", ['items' => [['user_id' => $this->leaver->ulid, 'decision' => 'disable', 'comment' => 'x']]], ['If-Match' => $etag])
        ->assertStatus(409)->assertJsonPath('code', 'ACCESS_REVIEW_SIGNED_OFF');
    $this->postJson("/api/v1/reports/access-reviews/{$id}/sign-off", [], ['If-Match' => $etag])->assertStatus(409);
    expect(DB::table('rpt_access_review_items')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all())->toBe($before)
        ->and(DB::table('aud_logs')->where('action', 'access_review.signed_off')->count())->toBe(1);
    $this->getJson('/api/v1/reports/access-reviews')->assertJsonPath('meta.due', false);
    startReview($this); // the next review may start
});

it('is closed to roles without audit.read', function (): void {
    $this->flushSession();
    $this->signInAs(['ADMIN']);
    $this->getJson('/api/v1/reports/access-reviews')->assertForbidden();
    $this->postJson('/api/v1/reports/access-reviews')->assertForbidden();
});
