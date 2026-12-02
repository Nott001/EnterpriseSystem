<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\AccessReviews;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Identity\Contracts\AccessReviewSource;
use Modules\Reporting\Domain\AccessReview;
use Modules\Reporting\Domain\AccessReviewSignedOff;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Domain\Clock;

/**
 * Access reviews (spec 11 §3.4, AC-05 and AC-07, ADR 035 items 17 and 18). One review is in progress at a time;
 * a signed-off review never changes.
 *
 * @phpstan-type Review array{id: string, status: string, version: int, started_by: string, started_at: string, signed_off_by: ?string, signed_off_at: ?string, item_count: int, pending_count: int, flagged_count: int}
 * @phpstan-type Item array{user_id: string, snapshot: array<string, mixed>, flags: list<string>, decision: string, comment: ?string, decided_by: ?string, decided_at: ?string}
 */
final readonly class AccessReviews
{
    public const SUBJECT = 'access_review';

    public function __construct(
        private AccessReviewSource $source,
        private EmployeeDirectory $employees,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /** @throws Conflict ACCESS_REVIEW_IN_PROGRESS */
    public function start(string $byUlid): string
    {
        return DB::transaction(function () use ($byUlid): string {
            // Lock the in-progress row (if any) so two starts can't both pass the check.
            if (DB::table('rpt_access_reviews')->where('status', AccessReview::IN_PROGRESS)->lockForUpdate()->exists()) {
                throw new Conflict('ACCESS_REVIEW_IN_PROGRESS', 'An access review is already in progress. Finish it first.');
            }
            $statuses = [];
            foreach ($this->employees->roster() as $e) {
                $statuses[$e['ulid']] = $e['status'];
            }
            $ulid = strtoupper((string) Str::ulid());
            $now = $this->now();
            $id = DB::table('rpt_access_reviews')->insertGetId([
                'ulid' => $ulid, 'started_by' => $byUlid, 'started_at' => $now, 'status' => AccessReview::IN_PROGRESS, 'version' => 1,
            ]);
            $rows = [];
            $flagged = 0;
            foreach ($this->source->snapshot() as $user) {
                $employeeStatus = $user['employee_ulid'] === null ? null : ($statuses[$user['employee_ulid']] ?? null);
                $flags = AccessReview::flags($user['status'], $user['employee_ulid'], $employeeStatus);
                $flagged += $flags === [] ? 0 : 1;
                $rows[] = [
                    'review_id' => $id, 'user_ulid' => $user['user_ulid'], 'decision' => 'pending',
                    'snapshot' => json_encode($user + ['employee_status' => $employeeStatus, 'flags' => $flags], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('rpt_access_review_items')->insert($chunk);
            }
            $this->audit->record('access_review.started', new AuditSubject(self::SUBJECT, $ulid), [], ['users' => count($rows), 'flagged' => $flagged]);

            return $ulid;
        });
    }

    /**
     * Reviews, newest first, and whether one is due (none signed off within the interval).
     *
     * @return array{rows: list<Review>, total: int, due: bool}
     */
    public function list(int $page, int $size): array
    {
        $total = DB::table('rpt_access_reviews')->count();
        $rows = DB::table('rpt_access_reviews')->orderByDesc('id')->forPage($page, $size)->get()->map(fn ($r) => $this->present($r))->all();

        return ['rows' => array_values($rows), 'total' => $total, 'due' => $this->due()];
    }

    public function due(): bool
    {
        $since = $this->clock->now()->modify('-'.(int) config('reporting.access_review_interval_days').' days')->format('Y-m-d H:i:s.u');

        return ! DB::table('rpt_access_reviews')->where('status', AccessReview::SIGNED_OFF)->where('signed_off_at', '>=', $since)->exists();
    }

    /** @return array{review: Review, items: list<Item>} */
    public function show(string $ulid): array
    {
        $review = $this->find($ulid);
        $items = DB::table('rpt_access_review_items')->where('review_id', $review->id)->orderBy('id')->get()->map(function ($i): array {
            /** @var array<string, mixed> $snapshot */
            $snapshot = json_decode((string) $i->snapshot, true, flags: JSON_THROW_ON_ERROR);
            /** @var list<string> $flags */
            $flags = $snapshot['flags'] ?? [];
            unset($snapshot['flags']);

            return [
                'user_id' => (string) $i->user_ulid, 'snapshot' => $snapshot, 'flags' => $flags, 'decision' => (string) $i->decision,
                'comment' => $i->comment === null ? null : (string) $i->comment, 'decided_by' => $i->decided_by === null ? null : (string) $i->decided_by,
                'decided_at' => self::iso($i->decided_at),
            ];
        })->all();

        return ['review' => $this->present($review), 'items' => array_values($items)];
    }

    /**
     * @param  list<array{user_id: string, decision: string, comment: ?string}>  $decisions
     *
     * @throws Conflict ACCESS_REVIEW_SIGNED_OFF
     * @throws PreconditionFailed ETAG_MISMATCH when the review moved on since $version
     */
    public function decide(string $ulid, int $version, array $decisions, string $deciderUlid): void
    {
        DB::transaction(function () use ($ulid, $version, $decisions, $deciderUlid): void {
            $review = $this->locked($ulid, $version);
            $domain = $this->domain($review);
            $changed = $this->guard(fn () => $domain->decide($decisions, $deciderUlid));
            $now = $this->now();
            foreach ($changed as $userUlid => $item) {
                DB::table('rpt_access_review_items')->where('review_id', $review->id)->where('user_ulid', $userUlid)
                    ->update(['decision' => $item['decision'], 'comment' => $item['comment'], 'decided_by' => $item['decided_by'], 'decided_at' => $now]);
            }
            DB::table('rpt_access_reviews')->where('id', $review->id)->update(['version' => $version + 1]);
            $this->audit->record('access_review.items_decided', new AuditSubject(self::SUBJECT, $ulid), [],
                ['decisions' => array_map(fn (string $u, array $i) => ['user_id' => $u, 'decision' => $i['decision']], array_keys($changed), $changed)]);
        });
    }

    /** @throws Conflict ACCESS_REVIEW_SIGNED_OFF */
    public function signOff(string $ulid, int $version, string $byUlid): void
    {
        DB::transaction(function () use ($ulid, $version, $byUlid): void {
            $review = $this->locked($ulid, $version);
            $this->guard(fn () => $this->domain($review)->signOff());
            DB::table('rpt_access_reviews')->where('id', $review->id)->update([
                'status' => AccessReview::SIGNED_OFF, 'signed_off_by' => $byUlid, 'signed_off_at' => $this->now(), 'version' => $version + 1,
            ]);
            $counts = DB::table('rpt_access_review_items')->where('review_id', $review->id)->groupBy('decision')->selectRaw('decision, COUNT(*) AS n')
                ->pluck('n', 'decision')->map(fn ($n) => (int) $n)->all();
            $this->audit->record('access_review.signed_off', new AuditSubject(self::SUBJECT, $ulid), ['status' => AccessReview::IN_PROGRESS],
                ['status' => AccessReview::SIGNED_OFF, 'decisions' => $counts], null, AuditOutcome::Success);
        });
    }

    public function versionOf(string $ulid): int
    {
        return (int) $this->find($ulid)->version;
    }

    private function find(string $ulid): \stdClass
    {
        return DB::table('rpt_access_reviews')->where('ulid', $ulid)->first() ?? throw new NotFound('ACCESS_REVIEW_NOT_FOUND', 'No access review has this ID.');
    }

    private function locked(string $ulid, int $version): \stdClass
    {
        $review = DB::table('rpt_access_reviews')->where('ulid', $ulid)->lockForUpdate()->first()
            ?? throw new NotFound('ACCESS_REVIEW_NOT_FOUND', 'No access review has this ID.');
        if ($review->status === AccessReview::SIGNED_OFF) {
            throw self::signedOff();
        }
        if ((int) $review->version !== $version) {
            throw new PreconditionFailed('ETAG_MISMATCH');
        }

        return $review;
    }

    private function domain(\stdClass $review): AccessReview
    {
        $items = [];
        foreach (DB::table('rpt_access_review_items')->where('review_id', $review->id)->get(['user_ulid', 'decision', 'comment', 'decided_by']) as $i) {
            $items[(string) $i->user_ulid] = ['decision' => (string) $i->decision, 'comment' => $i->comment === null ? null : (string) $i->comment,
                'decided_by' => $i->decided_by === null ? null : (string) $i->decided_by];
        }

        return new AccessReview((string) $review->status, $items);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function guard(callable $action): mixed
    {
        try {
            return $action();
        } catch (AccessReviewSignedOff) {
            throw self::signedOff();
        }
    }

    private static function signedOff(): Conflict
    {
        return new Conflict('ACCESS_REVIEW_SIGNED_OFF', 'This access review is signed off and can no longer change.');
    }

    /** @return Review */
    private function present(\stdClass $r): array
    {
        $counts = DB::table('rpt_access_review_items')->where('review_id', $r->id)
            ->selectRaw("COUNT(*) AS n, COALESCE(SUM(decision = 'pending'), 0) AS pending, COALESCE(SUM(JSON_LENGTH(snapshot, '$.flags') > 0), 0) AS flagged")->first();

        return [
            'id' => (string) $r->ulid, 'status' => (string) $r->status, 'version' => (int) $r->version, 'started_by' => (string) $r->started_by,
            'started_at' => (string) self::iso($r->started_at), 'signed_off_by' => $r->signed_off_by === null ? null : (string) $r->signed_off_by,
            'signed_off_at' => self::iso($r->signed_off_at), 'item_count' => (int) ($counts->n ?? 0), 'pending_count' => (int) ($counts->pending ?? 0),
            'flagged_count' => (int) ($counts->flagged ?? 0),
        ];
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private static function iso(mixed $value): ?string
    {
        return $value === null ? null : (new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
