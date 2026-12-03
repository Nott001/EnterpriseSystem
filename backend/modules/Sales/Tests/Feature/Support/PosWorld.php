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
        array_map(fn (UserRecord $u) => $this->linkToEmployee($u), $users);
        $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => array_map(fn (UserRecord $u) => $u->ulid, $users)])->assertOk();

        return $terminal;
    }

    /**
     * A VAT-inclusive profile taking all three methods, with T_SENIOR (30 %) and the statutory discount T_SCPWD
     * (with a reference); T_EMP exists but is not on the profile. Two items placed on one page. Published. Runs as the admin.
     *
     * @return array{profile: array<string, mixed>, page: array<string, mixed>, burger: array<string, mixed>, fries: array<string, mixed>}
     */
    protected function sellingProfile(): array
    {
        $types = [];
        foreach ([['T_SENIOR', 'percent_line', 300_000, false, true], ['T_SCPWD', 'statutory_senior_pwd', 200_000, true, true], ['T_EMP', 'percent_line', 150_000, false, false]] as [$code, $kind, $rate, $ref, $active]) {
            $types[$code] = $this->postJson('/api/v1/catalog/discount-types', [
                'code' => $code, 'kind' => $kind, 'name' => $code, 'rate_ppm' => $rate, 'requires_reference' => $ref, 'active' => $active,
            ])->assertCreated()->json('data.id');
        }
        $profile = $this->profile([
            'tax_mode' => 'vat_inclusive', 'vat_ppm' => 120_000, 'payment_methods' => ['CASH', 'CARD_EXTERNAL', 'EWALLET_EXTERNAL'],
            'discount_type_ids' => [$types['T_SENIOR'], $types['T_SCPWD']],
        ]);
        $page = $this->page($profile['id']);
        $burger = $this->product(['sku' => 'BURGER', 'name' => 'Burger', 'base_price_centavos' => 11_200]);
        $fries = $this->product(['sku' => 'FRIES', 'name' => 'Fries', 'base_price_centavos' => 5_000]);
        $page = $this->placeItems($page, [['product_id' => $burger['id']], ['product_id' => $fries['id']]])->assertOk()->json('data');
        $this->publish($profile['id'])->assertCreated();

        return ['profile' => $profile, 'page' => $page, 'burger' => $burger, 'fries' => $fries];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $payments
     */
    protected function sell(string $profileId, array $lines, array $payments, int $expected, ?string $key = null): TestResponse
    {
        return $this->postJson('/api/v1/pos/sales', [
            'profile_id' => $profileId, 'lines' => $lines, 'payments' => $payments, 'expected_amount_due_centavos' => $expected,
        ], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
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
