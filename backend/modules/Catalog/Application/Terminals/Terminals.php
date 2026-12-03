<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Terminals;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\CatalogAudit;
use Modules\Catalog\Application\CatalogErrors;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\TerminalRecord;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Terminals (spec 08 §2–3): profiles (at least one, exactly one default, none archived) and the users who may
 * operate them (active users with pos.sell or pos.authorize, ADR 029 item 4). Assignment changes are audited.
 */
final readonly class Terminals
{
    public const SUBJECT = 'terminal';

    public const MAX_USERS = 50;

    public const OPERATOR_PERMISSIONS = ['pos.sell', 'pos.authorize'];

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private CatalogAudit $audit,
        private UlidGenerator $ulids,
        private UserDirectory $users,
    ) {}

    /** @param array{code: string, name: string, location?: string|null, active?: bool} $input */
    public function create(array $input): TerminalRecord
    {
        return $this->transactions->run(function () use ($input): TerminalRecord {
            $terminal = new TerminalRecord;
            $terminal->ulid = $this->ulids->generate()->value;
            $terminal->code = $input['code'];
            $terminal->name = trim($input['name']);
            $terminal->location = self::blankToNull($input['location'] ?? null);
            $terminal->active = $input['active'] ?? true;
            try {
                $this->versioned->save($terminal);
            } catch (UniqueConstraintViolationException) {
                throw CatalogErrors::taken('code', 'Another terminal already uses this code.');
            }
            $this->audit->created('terminal.created', self::SUBJECT, $terminal->ulid, self::snapshot($terminal));

            return $terminal;
        });
    }

    /** @param array{name?: string, location?: string|null, active?: bool} $input */
    public function update(TerminalRecord $terminal, array $input): TerminalRecord
    {
        return $this->transactions->run(function () use ($terminal, $input): TerminalRecord {
            $before = self::snapshot($terminal);
            if (isset($input['name'])) {
                $terminal->name = trim($input['name']);
            }
            if (array_key_exists('location', $input)) {
                $terminal->location = self::blankToNull($input['location']);
            }
            if (array_key_exists('active', $input)) {
                $terminal->active = (bool) $input['active'];
            }
            $this->versioned->save($terminal);
            $this->audit->changed('terminal.updated', self::SUBJECT, $terminal->ulid, $before, self::snapshot($terminal));

            return $terminal;
        });
    }

    /** @param list<array{profile_id: string, is_default: bool}> $assignments */
    public function assignProfiles(TerminalRecord $terminal, array $assignments): TerminalRecord
    {
        return $this->transactions->run(function () use ($terminal, $assignments): TerminalRecord {
            $ulids = array_column($assignments, 'profile_id');
            if (count(array_unique($ulids)) !== count($ulids)) {
                throw CatalogErrors::field('profiles', 'List each profile once.');
            }
            if (count(array_filter($assignments, fn (array $a) => $a['is_default'])) !== 1) {
                throw CatalogErrors::field('profiles', 'Mark exactly one profile as the default.');
            }
            $profiles = ProfileRecord::query()->whereIn('ulid', $ulids)->get()->keyBy('ulid');
            $errors = [];
            foreach ($assignments as $i => $assignment) {
                $profile = $profiles[$assignment['profile_id']] ?? null;
                if ($profile === null) {
                    $errors["profiles.{$i}.profile_id"] = ['This profile does not exist.'];
                } elseif ($profile->status !== 'active') {
                    $errors["profiles.{$i}.profile_id"] = ['This profile is archived.'];
                }
            }
            if ($errors !== []) {
                throw CatalogErrors::fields($errors);
            }
            $before = $this->profileSummary($terminal);
            DB::table('cat_terminal_profiles')->where('terminal_id', $terminal->id)->delete();
            DB::table('cat_terminal_profiles')->insert(array_map(fn (array $a) => [
                'terminal_id' => $terminal->id, 'profile_id' => $profiles->get($a['profile_id'])?->id, 'is_default' => $a['is_default'],
            ], $assignments));
            $this->versioned->touch($terminal);
            $this->audit->changed('terminal.profiles_changed', self::SUBJECT, $terminal->ulid, ['profiles' => $before], ['profiles' => $this->profileSummary($terminal)]);

            return $terminal;
        });
    }

    /** @param list<string> $userUlids */
    public function assignUsers(TerminalRecord $terminal, array $userUlids): TerminalRecord
    {
        return $this->transactions->run(function () use ($terminal, $userUlids): TerminalRecord {
            $userUlids = array_values(array_unique($userUlids));
            $eligible = $this->users->withAnyPermission(self::OPERATOR_PERMISSIONS, linkedToEmployee: true);
            $errors = [];
            foreach ($userUlids as $i => $ulid) {
                if (! isset($eligible[$ulid])) {
                    $errors["user_ids.{$i}"] = ['Choose an active user who is linked to an employee and can sell or authorize on a POS.'];
                }
            }
            if ($errors !== []) {
                throw CatalogErrors::fields($errors);
            }
            $before = $this->userIds($terminal);
            DB::table('cat_terminal_users')->where('terminal_id', $terminal->id)->delete();
            DB::table('cat_terminal_users')->insert(array_map(fn (string $u) => ['terminal_id' => $terminal->id, 'user_ulid' => $u], $userUlids));
            $this->versioned->touch($terminal);
            $after = $this->userIds($terminal);
            $this->audit->changed('terminal.users_changed', self::SUBJECT, $terminal->ulid, ['user_ids' => $before], ['user_ids' => $after]);

            return $terminal;
        });
    }

    public function find(string $ulid): TerminalRecord
    {
        return TerminalRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    /** @return list<string> e.g. "food (default)" */
    private function profileSummary(TerminalRecord $terminal): array
    {
        return array_values(DB::table('cat_terminal_profiles as t')->join('cat_profiles as p', 'p.id', '=', 't.profile_id')
            ->where('t.terminal_id', $terminal->id)->orderBy('p.slug')->get(['p.slug', 't.is_default'])
            ->map(fn ($r) => (string) $r->slug.($r->is_default ? ' (default)' : ''))->all());
    }

    /** @return list<string> */
    private function userIds(TerminalRecord $terminal): array
    {
        return array_values(array_map(strval(...), DB::table('cat_terminal_users')->where('terminal_id', $terminal->id)->orderBy('user_ulid')->pluck('user_ulid')->all()));
    }

    /** @return array<string, mixed> */
    public static function snapshot(TerminalRecord $terminal): array
    {
        return ['code' => $terminal->code, 'name' => $terminal->name, 'location' => $terminal->location, 'active' => (bool) $terminal->active];
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
