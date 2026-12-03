<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Retention;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Privacy\Application\LegalHolds\HeldSubjectsQuery;
use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Privacy\Domain\RetentionRule;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionHandler;
use Modules\Shared\Domain\Clock;

/** Runs every active retention rule through its module's handler (ADR 036 items 13, 17 and 18). */
final readonly class RunRetention
{
    public function __construct(
        private ListRules $rules,
        private PrivacyParticipants $participants,
        private HeldSubjectsQuery $holds,
        private Clock $clock,
    ) {}

    public function run(bool $dryRun = false, ?string $runUlid = null): RetentionRunResult
    {
        return $this->runCategories(null, $dryRun, $runUlid);
    }

    /** @param  list<string>|null  $only */
    public function runCategories(?array $only, bool $dryRun = false, ?string $runUlid = null): RetentionRunResult
    {
        $runUlid = $runUlid ?? strtoupper((string) Str::ulid());
        $now = $this->clock->now();
        $held = $this->holds->active();
        $categories = [];
        $failures = [];

        foreach ($this->rules->all() as $rule) {
            if ($only !== null && ! in_array($rule->category, $only, true)) {
                continue;
            }

            $handler = $this->participants->handlers()[$rule->category] ?? null;
            if ($handler === null) {
                continue;
            }

            try {
                $result = $this->execute($handler, $rule, $held, $now, $dryRun);
                $categories[] = $result;

                DB::table('prv_disposal_log')->insert([
                    'run_ulid' => $runUlid,
                    'category' => $rule->category,
                    'rule_version' => $rule->version,
                    'action' => $result['action'],
                    'record_count' => $result['count'],
                    'dry_run' => $dryRun,
                    'occurred_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
            } catch (\Throwable $e) {
                $failures[] = ['category' => $rule->category, 'error' => $e->getMessage()];
                Log::alert('RETENTION_FAILED', [
                    'run_ulid' => $runUlid,
                    'category' => $rule->category,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return new RetentionRunResult($runUlid, $categories, $failures);
    }

    /**
     * @return array{category: string, rule_version: int, action: string, count: int}
     */
    private function execute(RetentionHandler $handler, RetentionRule $rule, HeldSubjects $held, DateTimeImmutable $now, bool $dryRun): array
    {
        $action = $rule->action;
        $count = $handler->count($rule->retainDays, $held, $now);

        if (! $dryRun) {
            $disposed = $handler->dispose($rule->retainDays, $held, $now, 500);
            $count = $disposed->count;
            $action = $disposed->action;
        }

        return [
            'category' => $rule->category,
            'rule_version' => $rule->version,
            'action' => $action,
            'count' => $count,
        ];
    }
}
