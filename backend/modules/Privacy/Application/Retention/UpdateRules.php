<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Retention;

use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Domain\RetentionRule;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** PUT /privacy/retention-rules: a change writes a new version and deactivates the old one (ADR 036 item 15). */
final readonly class UpdateRules
{
    public function __construct(
        private TransactionManager $transactions,
        private AuditLogger $audit,
        private Clock $clock,
        private ListRules $list,
    ) {}

    /**
     * @param  list<array{category: string, retain_days: int, basis_note: string}>  $rules
     * @return list<RetentionRule>
     */
    public function handle(array $rules, string $reason, string $actorUlid): array
    {
        return $this->transactions->run(function () use ($rules, $reason, $actorUlid): array {
            $categories = array_map(static fn (array $rule): string => $rule['category'], $rules);

            if (count($categories) !== count(array_unique($categories))) {
                throw new DomainRuleViolation('RETENTION_DUPLICATE_CATEGORY', 'Each category can appear only once.');
            }

            /** @var array<string, array{id: int, category: string, retain_days: int, action: string, basis_note: string, version: int}> $active */
            $active = DB::table('prv_retention_rules')
                ->where('active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->mapWithKeys(static fn (object $row): array => [(string) $row->category => [
                    'id' => (int) $row->id,
                    'category' => (string) $row->category,
                    'retain_days' => (int) $row->retain_days,
                    'action' => (string) $row->action,
                    'basis_note' => (string) $row->basis_note,
                    'version' => (int) $row->version,
                ]])
                ->all();

            $unknown = array_values(array_diff($categories, array_keys($active)));
            if ($unknown !== []) {
                throw new DomainRuleViolation(
                    'RETENTION_UNKNOWN_CATEGORY',
                    'One of the categories is not in the retention register.',
                    ['categories' => $unknown],
                );
            }

            $now = $this->clock->now()->format('Y-m-d H:i:s.u');
            $changed = [];
            $versions = [];

            foreach ($rules as $rule) {
                $category = $rule['category'];
                $current = $active[$category];

                if ($current['retain_days'] === $rule['retain_days'] && $current['basis_note'] === $rule['basis_note']) {
                    continue;
                }

                RetentionRule::assertAtLeastFloor($category, $rule['retain_days']);
                $version = $current['version'] + 1;

                DB::table('prv_retention_rules')->where('id', $current['id'])->update(['active' => false]);
                DB::table('prv_retention_rules')->insert([
                    'category' => $category,
                    'retain_days' => $rule['retain_days'],
                    'action' => $current['action'],
                    'basis_note' => $rule['basis_note'],
                    'version' => $version,
                    'active' => true,
                    'updated_by' => $actorUlid,
                    'updated_at' => $now,
                ]);

                $changed[] = $category;
                $versions[$category] = $version;
            }

            if ($changed !== []) {
                $this->audit->record(
                    'privacy.retention_rules_updated',
                    new AuditSubject('privacy.retention_rules'),
                    [],
                    ['categories' => $changed, 'versions' => $versions],
                    $reason,
                );
            }

            return $this->list->all();
        });
    }
}
