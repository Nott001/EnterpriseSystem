<?php

declare(strict_types=1);

namespace Modules\Payroll\Application\RuleSets;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Payroll\Application\PayrollAudit;
use Modules\Payroll\Application\PayrollErrors;
use Modules\Payroll\Domain\Engine\RuleSet;
use Modules\Payroll\Domain\RuleSets\RuleSetValidator;
use Modules\Payroll\Infrastructure\Persistence\RuleSetRecord;
use Modules\Payroll\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Rule sets (spec 10 §2.2, ADR 034 items 12–13): drafts are created new or cloned, edited, then activated with an
 * `effective_from`. Activation retires the code's previously active version. Only drafts change. Every change is
 * audited (LOG-03).
 */
final readonly class RuleSets
{
    public const SUBJECT = 'pay_rule_set';

    public const DRAFT = 'draft';

    public const ACTIVE = 'active';

    public const RETIRED = 'retired';

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private PayrollAudit $audit,
        private UlidGenerator $ulids,
        private ActorResolver $actors,
    ) {}

    /** @return list<RuleSetRecord> */
    public function all(?string $status = null): array
    {
        $query = RuleSetRecord::query()->orderBy('code')->orderByDesc('version');
        if ($status !== null) {
            $query->where('status', $status);
        }

        return array_values($query->get()->all());
    }

    public function find(string $ulid): RuleSetRecord
    {
        return RuleSetRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    /** The parsed engine rule set. Stored definitions were validated on write. */
    public static function parse(RuleSetRecord $record): RuleSet
    {
        return RuleSetValidator::parse($record->definition);
    }

    /**
     * A new draft, or a clone of `from_id` (ADR 034 item 13): the clone keeps the code and takes the next version,
     * or takes a new code and starts at version 1. A new draft without a source needs a new code and a definition.
     *
     * @param  array{from_id?: string, code?: string, name?: string, definition?: array<string, mixed>}  $input
     */
    public function createDraft(array $input): RuleSetRecord
    {
        return $this->transactions->run(function () use ($input): RuleSetRecord {
            $source = isset($input['from_id']) ? $this->find($input['from_id']) : null;
            if ($source === null && (! isset($input['code'], $input['name'], $input['definition']))) {
                $missing = [];
                foreach (['code' => 'Enter a code.', 'name' => 'Enter a name.', 'definition' => 'Enter the rule set definition.'] as $field => $message) {
                    if (! isset($input[$field])) {
                        $missing[$field] = [$message];
                    }
                }
                throw new DomainRuleViolation('VALIDATION_FAILED', count($missing).' fields need attention.', ['errors' => $missing]);
            }

            $code = $input['code'] ?? $source->code ?? '';
            $definition = $input['definition'] ?? $source->definition ?? [];
            self::validate($definition);

            $sameCode = $source !== null && $code === $source->code;
            $latest = RuleSetRecord::query()->where('code', $code)->max('version');
            if (! $sameCode && $latest !== null) {
                throw new Conflict('CONFLICT', 'Another rule set already uses this code. Clone that one, or choose a new code.',
                    ['errors' => ['code' => ['Another rule set already uses this code.']]]);
            }

            $record = new RuleSetRecord;
            $record->ulid = $this->ulids->generate()->value;
            $record->code = $code;
            $record->version = $latest === null ? 1 : ((int) $latest) + 1;
            $record->name = trim($input['name'] ?? $source->name ?? $code);
            $record->definition = $definition;
            $record->status = self::DRAFT;
            $record->effective_from = null;
            $record->created_by = $this->actor();
            try {
                $this->versioned->save($record, 'row_version');
            } catch (UniqueConstraintViolationException) {
                throw new Conflict('CONFLICT', 'Someone else created a version of this rule set at the same time. Try again.');
            }
            $this->audit->created($source === null ? 'pay_rule_set.created' : 'pay_rule_set.cloned', self::SUBJECT, $record->ulid,
                self::snapshot($record) + ($source === null ? [] : ['from_id' => $source->ulid]));

            return $record;
        });
    }

    /** @param array{name?: string, definition?: array<string, mixed>} $input */
    public function update(RuleSetRecord $record, array $input): RuleSetRecord
    {
        return $this->transactions->run(function () use ($record, $input): RuleSetRecord {
            if ($record->status !== self::DRAFT) {
                throw PayrollErrors::ruleSetNotEditable();
            }
            $before = self::snapshot($record);
            if (isset($input['name'])) {
                $record->name = trim($input['name']);
            }
            if (isset($input['definition'])) {
                self::validate($input['definition']);
                $record->definition = $input['definition'];
            }
            $this->versioned->save($record, 'row_version');
            $this->audit->changed('pay_rule_set.updated', self::SUBJECT, $record->ulid, $before, self::snapshot($record));

            return $record;
        });
    }

    /** Activates a draft from `effective_from` and retires the code's previously active version (ADR 034 item 12). */
    public function activate(RuleSetRecord $record, string $effectiveFrom): RuleSetRecord
    {
        return $this->transactions->run(function () use ($record, $effectiveFrom): RuleSetRecord {
            if ($record->status !== self::DRAFT) {
                throw PayrollErrors::ruleSetNotEditable();
            }
            self::validate($record->definition);

            $previous = RuleSetRecord::query()->where('code', $record->code)->where('status', self::ACTIVE)->lockForUpdate()->get();
            foreach ($previous as $old) {
                $old->status = self::RETIRED;
                $this->versioned->save($old, 'row_version');
                $this->audit->event('pay_rule_set.retired', self::SUBJECT, $old->ulid, ['status' => self::ACTIVE], ['status' => self::RETIRED, 'replaced_by' => $record->ulid]);
            }

            $before = self::snapshot($record);
            $record->status = self::ACTIVE;
            $record->effective_from = $effectiveFrom;
            $record->activated_by = $this->actor();
            $record->activated_at = $this->versioned->now();
            $this->versioned->save($record, 'row_version');
            $this->audit->changed('pay_rule_set.activated', self::SUBJECT, $record->ulid, $before, self::snapshot($record));

            return $record;
        });
    }

    /** @param array<string, mixed> $definition */
    private static function validate(array $definition): void
    {
        try {
            RuleSetValidator::parse($definition);
        } catch (DomainRuleViolation $e) {
            throw PayrollErrors::underDefinition($e);
        }
    }

    private function actor(): string
    {
        return $this->actors->currentUserUlid() ?? throw new \LogicException('Rule set changes need a signed-in user.');
    }

    /** @return array<string, mixed> */
    public static function snapshot(RuleSetRecord $record): array
    {
        return [
            'code' => $record->code, 'version' => (int) $record->version, 'name' => $record->name, 'status' => $record->status,
            'effective_from' => $record->effective_from, 'definition' => $record->definition,
        ];
    }
}
