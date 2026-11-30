<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Modules\Settings\Contracts\Events\SettingsChanged;
use Modules\Settings\Contracts\SettingsAuditTrail;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/**
 * The one write path for settings. In a single transaction it locks the group, checks the ETag, writes every
 * changed key with a versioned UPDATE or an INSERT, and writes one audit row with the before and after of the
 * changed keys. A lost race anywhere answers 412 and nothing is written. Unchanged values are not written,
 * audited or announced. SettingsChanged goes out per changed key after the commit.
 */
final readonly class SettingsWriter
{
    public const STALE_MESSAGE = 'Someone else changed these settings. Reload to see them.';

    public function __construct(
        private SettingsGroups $groups,
        private SettingsGroupStore $store,
        private TransactionManager $transactions,
        private SettingsAuditTrail $audit,
        private ActorResolver $actor,
        private Clock $clock,
        private Dispatcher $events,
    ) {}

    /**
     * @param  array<string, mixed>  $values  Already validated against their definitions.
     * @param  string|null  $ifMatch  The ETag the caller last read; null skips the check (the logo upload).
     * @param  (callable(array<string, mixed>, array<string, mixed>): void)|null  $onChanged  Called inside the
     *                                                                                        transaction with the before and after of the changed keys.
     */
    public function write(string $group, array $values, ?string $ifMatch, string $action, ?callable $onChanged = null): SettingsGroupView
    {
        $definitions = [];
        foreach ($this->groups->definitions($group) as $definition) {
            $definitions[$definition->key] = $definition;
        }

        try {
            return $this->transactions->run(function () use ($group, $values, $ifMatch, $action, $definitions, $onChanged): SettingsGroupView {
                $rows = $this->store->rows($group, lock: true);
                if ($ifMatch !== null && ! hash_equals($this->groups->etag($group, $rows), $ifMatch)) {
                    throw self::stale();
                }

                $before = [];
                $after = [];
                foreach ($values as $key => $value) {
                    $current = SettingsGroups::effectiveValue($definitions[$key], $rows[$key] ?? null);
                    if ($current !== $value) {
                        $before[$key] = $current;
                        $after[$key] = $value;
                    }
                }
                if ($after === []) {
                    return $this->groups->view($group, $rows);
                }

                $actor = $this->actor->currentUserUlid();
                $now = $this->clock->now();
                foreach ($after as $key => $value) {
                    $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    $row = $rows[$key] ?? null;
                    $written = $row === null
                        ? $this->store->insert($group, $key, $json, $actor, $now)
                        : $this->store->update($group, $key, $json, $row->version, $actor, $now);
                    if (! $written) {
                        throw self::stale();
                    }
                }

                $this->audit->record($action, 'settings.'.$group, null, $before, $after);
                if ($onChanged !== null) {
                    $onChanged($before, $after);
                }
                $this->transactions->afterCommit(function () use ($group, $after): void {
                    foreach (array_keys($after) as $key) {
                        $this->events->dispatch(new SettingsChanged($group, $key));
                    }
                });

                return $this->groups->view($group, $this->store->rows($group));
            });
        } catch (DeadlockException) {
            // Two first-time writers of the same group can deadlock on the gap lock; one of them loses.
            throw self::stale();
        } catch (QueryException $e) {
            if (in_array($e->errorInfo[1] ?? null, [1205, 1213], true)) {
                throw self::stale();
            }
            throw $e;
        }
    }

    private static function stale(): PreconditionFailed
    {
        return new PreconditionFailed('ETAG_MISMATCH', self::STALE_MESSAGE);
    }
}
