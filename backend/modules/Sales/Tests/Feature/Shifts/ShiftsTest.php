<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

beforeEach(function (): void {
    $this->admin = $this->signInAs(['ADMIN']);
    $this->cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $this->other = $this->makeUser(['CASHIER'], ['display_name' => 'Cash Two']);
    $this->supervisor = $this->makeUser(['TEST_SUPERVISOR'], ['display_name' => 'Sup One']);
    $this->t01 = $this->posTerminal([$this->cashier, $this->other, $this->supervisor], null, ['code' => 'T01']);
    $this->t02 = $this->posTerminal([$this->cashier], null, ['code' => 'T02']);
});

it('lists terminals, selects one automatically when only one is assigned, and refuses unassigned ones (ADR 030 item 5)', function (): void {
    $this->flushSession();
    $this->signInExisting($this->other);
    $this->getJson('/api/v1/pos/context')->assertOk()
        ->assertJsonPath('data.terminal.code', 'T01')->assertJsonPath('data.shift', null)->assertJsonCount(1, 'data.terminals');
    $this->getJson('/api/v1/auth/me')->assertJsonPath('data.terminal.id', $this->t01['id']);
    $this->postJson('/api/v1/pos/context/terminal', ['terminal_id' => $this->t02['id']])->assertForbidden()->assertJsonPath('code', 'TERMINAL_NOT_ASSIGNED');

    $this->flushSession();
    $this->signInExisting($this->cashier);
    $this->getJson('/api/v1/pos/context')->assertOk()->assertJsonPath('data.terminal', null)->assertJsonCount(2, 'data.terminals');
    $this->postJson('/api/v1/pos/shifts', ['opening_float_centavos' => 0])->assertStatus(409)->assertJsonPath('code', 'TERMINAL_NOT_SELECTED');
    $this->postJson('/api/v1/pos/context/terminal', ['terminal_id' => $this->t02['id']])->assertOk()->assertJsonPath('data.terminal.code', 'T02');

    // Administrators authorize at terminals (pos.authorize, ADR 042): they reach the context, with no terminal assigned.
    $this->flushSession();
    $this->signInExisting($this->admin);
    $this->getJson('/api/v1/pos/context')->assertOk()->assertJsonCount(0, 'data.terminals');

    $this->flushSession();
    $this->signInAs(['HR']);
    $this->getJson('/api/v1/pos/context')->assertForbidden();
});

it('opens one shift per terminal and per cashier, and blocks switching terminals while open', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $shift = $this->openShift(150_000)->assertCreated()
        ->assertJsonPath('data.status', 'open')->assertJsonPath('data.cashier.display_name', 'Cash One')
        ->assertJsonPath('data.cash.expected_centavos', 150_000)->json('data');
    $this->openShift()->assertStatus(409)->assertJsonPath('code', 'SHIFT_ALREADY_OPEN');
    $this->postJson('/api/v1/pos/context/terminal', ['terminal_id' => $this->t02['id']])->assertStatus(409)->assertJsonPath('code', 'TERMINAL_SWITCH_BLOCKED');
    $this->postJson('/api/v1/pos/shifts', ['opening_float_centavos' => -1])->assertStatus(422);

    $this->atTerminal($this->other, $this->t01['id']);
    $this->openShift()->assertStatus(409)->assertJsonPath('code', 'SHIFT_ALREADY_OPEN');
    $this->getJson('/api/v1/pos/shifts/current')->assertOk()->assertJsonPath('data.id', $shift['id']);
    expect(DB::table('aud_logs')->where('action', 'pos.shift.opened')->count())->toBe(1);
});

it('records paid-in and paid-out on the cashier\'s own shift only, with a reason and no PAN (ADR 030 item 13)', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $id = $this->openShift(100_000)->json('data.id');
    $url = "/api/v1/pos/shifts/{$id}/cash-movements";

    $this->postJson($url, ['type' => 'paid_in', 'amount_centavos' => 50_000, 'reason' => 'Change fund top-up'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()
        ->assertJsonPath('data.cash.expected_centavos', 150_000);
    $this->postJson($url, ['type' => 'paid_out', 'amount_centavos' => 20_000, 'reason' => 'Ice delivery'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()
        ->assertJsonPath('data.cash.expected_centavos', 130_000)->assertJsonPath('data.cash.paid_out', 20_000);
    $this->postJson($url, ['type' => 'paid_out', 'amount_centavos' => 1_000_001, 'reason' => 'Too much'], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422);
    $this->postJson($url, ['type' => 'sale_in', 'amount_centavos' => 100, 'reason' => 'Sneaky'], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422);
    $this->postJson($url, ['type' => 'paid_in', 'amount_centavos' => 100, 'reason' => 'card 4111 1111 1111 1111'], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422)
        ->assertJsonPath('code', 'PAN_DETECTED');

    $this->atTerminal($this->other, $this->t01['id']);
    $this->postJson($url, ['type' => 'paid_in', 'amount_centavos' => 100, 'reason' => 'Not mine'], ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
    expect(DB::table('aud_logs')->whereIn('action', ['pos.cash.paid_in', 'pos.cash.paid_out'])->count())->toBe(2);
});

it('takes X-readings for the cashier or a supervisor, and hides other terminals\' shifts: BOLA', function (): void {
    $this->atTerminal($this->cashier, $this->t02['id']);
    $t02Shift = $this->openShift()->json('data.id');

    $this->atTerminal($this->other, $this->t01['id']);
    $id = $this->openShift(100_000)->json('data.id');
    $this->postJson("/api/v1/pos/shifts/{$id}/x-reading")->assertCreated()
        ->assertJsonPath('data.type', 'X')->assertJsonPath('data.data.receipts.count', 0)
        ->assertJsonPath('data.data.cash.expected_centavos', 100_000)->assertJsonPath('data.cashier_name', 'Cash Two');
    $this->postJson("/api/v1/pos/shifts/{$t02Shift}/x-reading")->assertNotFound()->assertJsonPath('code', 'SHIFT_NOT_FOUND');
    $this->postJson("/api/v1/pos/shifts/{$t02Shift}/cash-movements", ['type' => 'paid_in', 'amount_centavos' => 1, 'reason' => 'Other till'], ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();

    $this->atTerminal($this->supervisor, $this->t01['id']);
    $this->postJson("/api/v1/pos/shifts/{$id}/x-reading")->assertCreated();
});

it('closes with a denomination count, a variance and an immutable Z-reading', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $id = $this->openShift(100_000)->json('data.id');

    $this->postJson("/api/v1/pos/shifts/{$id}/close", ['counts' => []], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(401)->assertJsonPath('code', 'REAUTH_REQUIRED');
    $this->closeShift($id, [7 => 1])->assertStatus(422)->assertJsonPath('code', 'DENOMINATION_INVALID');

    $key = (string) Str::uuid();
    $res = $this->closeShift($id, [50_000 => 1, 20_000 => 2, 5_000 => 1, 25 => 4], key: $key)->assertOk()
        ->assertJsonPath('data.shift.status', 'closed')->assertJsonPath('data.shift.counted_cash_centavos', 95_100)
        ->assertJsonPath('data.shift.expected_cash_centavos', 100_000)->assertJsonPath('data.shift.variance_centavos', -4_900)
        ->assertJsonPath('data.reading.type', 'Z')->assertJsonPath('data.reading.data.closing.variance_centavos', -4_900);
    $this->closeShift($id, [50_000 => 1, 20_000 => 2, 5_000 => 1, 25 => 4], key: $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect($res->json('data.reading.id'))->toBe($this->closeShift($id, [50_000 => 1, 20_000 => 2, 5_000 => 1, 25 => 4], key: $key)->json('data.reading.id'));
    $this->closeShift($id, [100 => 1])->assertStatus(409)->assertJsonPath('code', 'NO_OPEN_SHIFT');

    expect(DB::table('pos_cash_counts')->where('shift_id', DB::table('pos_shifts')->where('ulid', $id)->value('id'))->sum('count'))->toEqual(8)
        ->and(DB::table('aud_logs')->where('action', 'pos.shift.closed')->count())->toBe(1)
        ->and(fn () => DB::table('pos_readings')->where('type', 'Z')->update(['type' => 'X']))->toThrow(QueryException::class);
    $this->getJson('/api/v1/pos/context')->assertJsonPath('data.shift', null);
});

it('needs a note and a supervisor authorization above the variance threshold, never the cashier\'s own', function (): void {
    $this->atTerminal($this->supervisor, $this->t01['id']);
    $ownId = $this->openShift(0)->json('data.id');
    $this->authorize($this->supervisor, 'variance', ['shift_id' => $ownId])->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_SELF');
    $this->closeShift($ownId, [])->assertOk();

    $this->atTerminal($this->cashier, $this->t01['id']);
    $id = $this->openShift(100_000)->json('data.id');
    $this->closeShift($id, [50_000 => 1])->assertStatus(422)->assertJsonPath('code', 'VARIANCE_NEEDS_AUTHORIZATION')->assertJsonValidationErrors('note');
    $this->closeShift($id, [50_000 => 1], ['note' => 'Short'])->assertStatus(422)->assertJsonValidationErrors('authorization_id');

    $this->authorize($this->supervisor, 'variance', ['shift_id' => $id], 'wrong password')->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID');
    $this->authorize($this->other, 'variance', ['shift_id' => $id])->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID'); // no pos.authorize
    $auth = $this->authorize($this->supervisor, 'variance', ['shift_id' => $id])->assertCreated()->json('data.id');

    $this->closeShift($id, [50_000 => 1], ['note' => 'Short ₱500, recounted', 'authorization_id' => $auth])->assertOk()
        ->assertJsonPath('data.shift.variance_centavos', -50_000)->assertJsonPath('data.shift.variance_authorized_by.display_name', 'Sup One');
    expect(DB::table('pos_authorizations')->where('ulid', $auth)->value('used_at'))->not->toBeNull()
        ->and(DB::table('aud_logs')->where('action', 'pos.authorization.denied')->count())->toBe(2);
});

it('refuses a used, expired or mismatched authorization', function (): void {
    $clock = new FrozenClock(new DateTimeImmutable);
    $this->app->instance(Clock::class, $clock);
    $this->atTerminal($this->cashier, $this->t01['id']);
    $id = $this->openShift(100_000)->json('data.id');
    $auth = $this->authorize($this->supervisor, 'variance', ['shift_id' => $id])->json('data.id');

    $clock->advance('+121 seconds');
    $this->closeShift($id, [], ['note' => 'Empty drawer', 'authorization_id' => $auth])->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID');
    $clock->advance('-121 seconds');
    $this->closeShift($id, [], ['note' => 'Empty drawer', 'authorization_id' => $auth])->assertOk();
    $this->atTerminal($this->cashier, $this->t01['id']);
    $id = $this->openShift(100_000)->json('data.id');
    $this->closeShift($id, [], ['note' => 'Reused', 'authorization_id' => $auth])->assertForbidden()->assertJsonPath('code', 'AUTHORIZATION_INVALID');
    $this->authorize($this->supervisor, 'void', ['shift_id' => $id])->assertStatus(422);
    $this->authorize($this->supervisor, 'variance', ['shift_id' => '01KB0ZZZZZZZZZZZZZZZZZZZZZ'])->assertNotFound();
});

it('lets an assigned supervisor close another cashier\'s abandoned shift with a reason (ADR 030 item 6)', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $id = $this->openShift(0)->json('data.id');

    $this->atTerminal($this->other, $this->t01['id']);
    $this->closeShift($id, [])->assertForbidden();

    $this->atTerminal($this->supervisor, $this->t01['id']);
    $this->closeShift($id, [])->assertStatus(422)->assertJsonValidationErrors('note');
    $this->closeShift($id, [], ['note' => 'Cashier left without closing'])->assertOk()
        ->assertJsonPath('data.shift.closed_by.display_name', 'Sup One')->assertJsonPath('data.shift.cashier.display_name', 'Cash One')
        ->assertJsonPath('data.reading.cashier_name', 'Cash One')->assertJsonPath('data.reading.generated_by.display_name', 'Sup One');
});
