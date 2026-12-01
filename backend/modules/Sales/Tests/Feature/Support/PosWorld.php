<?php

declare(strict_types=1);

namespace Modules\Sales\Tests\Feature\Support;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Catalog\Tests\Feature\Support\CatalogApi;
use Modules\Identity\Infrastructure\Persistence\UserRecord;

/**
 * A POS world for Sales feature tests: an admin publishes a profile and creates terminals, then cashiers and
 * supervisors are assigned. Requires SignsIn.
 */
trait PosWorld
{
    use CatalogApi;

    protected UserRecord $admin;

    /** @var array<string, mixed> */
    protected array $published;

    /**
     * Publishes a one-page profile and returns its parts.
     *
     * @return array{profile: array<string, mixed>, page: array<string, mixed>, product: array<string, mixed>}
     */
    protected function publishedProfile(): array
    {
        $parts = $this->publishableProfile();
        $this->publish($parts['profile']['id'])->assertCreated();

        return $this->published = $parts;
    }

    /**
     * A terminal with the given profile and users assigned. Runs as the admin.
     *
     * @param  list<UserRecord>  $users
     * @return array<string, mixed>
     */
    protected function posTerminal(array $users, ?string $profileId = null, array $overrides = []): array
    {
        $terminal = $this->terminal($overrides);
        if ($profileId !== null) {
            $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/profiles", ['profiles' => [['profile_id' => $profileId, 'is_default' => true]]])->assertOk();
        }
        $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => array_map(fn (UserRecord $u) => $u->ulid, $users)])->assertOk();

        return $terminal;
    }

    /** Signs $user in on a fresh session, bound to $terminalId. */
    protected function atTerminal(UserRecord $user, string $terminalId): void
    {
        $this->flushSession();
        $this->signInExisting($user);
        $this->postJson('/api/v1/pos/context/terminal', ['terminal_id' => $terminalId])->assertOk();
    }

    protected function openShift(int $float = 200_000): TestResponse
    {
        return $this->postJson('/api/v1/pos/shifts', ['opening_float_centavos' => $float]);
    }

    /** @param array<int, int> $counts */
    protected function closeShift(string $shiftId, array $counts, array $extra = [], ?string $key = null): TestResponse
    {
        $this->satisfyReauth();
        $rows = [];
        foreach ($counts as $denomination => $count) {
            $rows[] = ['denomination_centavos' => $denomination, 'count' => $count];
        }

        return $this->postJson("/api/v1/pos/shifts/{$shiftId}/close", ['counts' => $rows] + $extra, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    protected function authorize(UserRecord $supervisor, string $action, array $target, ?string $password = null): TestResponse
    {
        return $this->postJson('/api/v1/pos/authorizations', [
            'username' => $supervisor->username, 'password' => $password ?? self::TEST_PASSWORD, 'action' => $action,
        ] + $target);
    }
}
