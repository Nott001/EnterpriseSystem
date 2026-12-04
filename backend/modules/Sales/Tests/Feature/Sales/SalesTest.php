<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sales\Tests\Feature\Support\PosWorld;
use Tests\Support\SignsIn;

uses(SignsIn::class, PosWorld::class);

pest()->group('control:PCI-01', 'control:PCI-02');

beforeEach(function (): void {
    $this->admin = $this->signInAs(['ADMIN']);
    $this->cashier = $this->makeUser(['CASHIER'], ['display_name' => 'Cash One']);
    $this->other = $this->makeUser(['CASHIER'], ['display_name' => 'Cash Two']);
    $this->supervisor = $this->makeUser(['TEST_SUPERVISOR'], ['display_name' => 'Sup One']);
    $this->world = $this->sellingProfile();
    $this->pid = $this->world['profile']['id'];
    $this->t01 = $this->posTerminal([$this->cashier, $this->supervisor], $this->pid, ['code' => 'T01']);
    $this->t02 = $this->posTerminal([$this->other], $this->pid, ['code' => 'T02']);
    $this->burger = ['product_id' => $this->world['burger']['id'], 'qty' => 1];
    $this->fries = ['product_id' => $this->world['fries']['id'], 'qty' => 2];
});

function cash(int $amount): array
{
    return ['method' => 'CASH', 'amount_centavos' => $amount];
}

it('quotes a cart from the current published version with the VAT breakdown', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->postJson('/api/v1/pos/quotes', ['profile_id' => $this->pid, 'lines' => [$this->burger, $this->fries]])->assertOk()
        ->assertJsonPath('data.amount_due_centavos', 21_200)->assertJsonPath('data.vatable_sales_centavos', 18_929)
        ->assertJsonPath('data.vat_amount_centavos', 2_271)->assertJsonPath('data.lines.1.line_gross_centavos', 10_000)
        ->assertJsonPath('data.lines.0.name', 'Burger')->assertJsonPath('data.payment', null);
    $this->postJson('/api/v1/pos/quotes', ['profile_id' => $this->pid, 'lines' => []])->assertStatus(422)->assertJsonPath('code', 'CART_EMPTY');
    $this->postJson('/api/v1/pos/quotes', ['profile_id' => $this->pid, 'lines' => [['product_id' => $this->world['burger']['id'], 'qty' => 10_000]]])
        ->assertStatus(422)->assertJsonPath('code', 'QTY_OUT_OF_RANGE')->assertJsonValidationErrors('lines.0');
});

it('completes cash sales with continuous receipt numbers, change and the cash ledger', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $shift = $this->openShift(100_000)->json('data.id');

    $first = $this->sell($this->pid, [$this->burger, $this->fries], [cash(50_000)], 21_200)->assertCreated()
        ->assertJsonPath('data.receipt_no', 'T01-00000001')->assertJsonPath('data.cashier_name', 'Cash One')
        ->assertJsonPath('data.totals.change_centavos', 28_800)->assertJsonPath('data.legal.text', 'This is not an official receipt.')
        ->assertHeader('Location');
    $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertCreated()->assertJsonPath('data.receipt_no', 'T01-00000002');

    $this->getJson('/api/v1/pos/shifts/current')->assertJsonPath('data.cash.expected_centavos', 100_000 + 21_200 + 11_200)
        ->assertJsonPath('data.cash.sale_in', 61_200)->assertJsonPath('data.cash.change_out', 28_800);
    $this->sell($this->pid, [$this->burger], [cash(11_199)], 11_200)->assertStatus(422)->assertJsonPath('code', 'PAYMENT_INSUFFICIENT');
    $this->sell($this->pid, [$this->burger], [['method' => 'CARD_EXTERNAL', 'amount_centavos' => 11_300, 'reference_no' => 'A1B2C3']], 11_200)
        ->assertStatus(422)->assertJsonPath('code', 'NONCASH_EXCEEDS_DUE');

    $this->postJson("/api/v1/pos/shifts/{$shift}/x-reading")->assertJsonPath('data.data.receipts.count', 2)
        ->assertJsonPath('data.data.receipts.first', 'T01-00000001')->assertJsonPath('data.data.sales.net_centavos', 32_400)
        ->assertJsonPath('data.data.payments.0.method', 'CASH');
    expect($first->json('data.lines.1.qty'))->toBe(2);
});

it('issues receipt numbers per terminal from a locked counter, without gaps across 20 sales', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    foreach (range(1, 20) as $n) {
        $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertCreated();
    }
    $this->atTerminal($this->other, $this->t02['id']);
    $this->openShift();
    $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertJsonPath('data.receipt_no', 'T02-00000001');

    expect(DB::table('pos_sales')->where('terminal_code', 'T01')->orderBy('id')->pluck('receipt_no')->all())
        ->toBe(array_map(fn ($n) => sprintf('T01-%08d', $n), range(1, 20)))
        ->and(DB::table('pos_receipt_counters')->orderBy('last_seq')->pluck('last_seq')->all())->toEqual([1, 20]);
});

it('replays a retried sale with the same Idempotency-Key instead of charging twice', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $key = (string) Str::uuid();
    $one = $this->sell($this->pid, [$this->burger], [cash(20_000)], 11_200, $key)->assertCreated()->json('data.receipt_no');
    $two = $this->sell($this->pid, [$this->burger], [cash(20_000)], 11_200, $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->json('data.receipt_no');

    expect($two)->toBe($one)->and(DB::table('pos_sales')->count())->toBe(1);
});

it('answers 409 PRICE_CHANGED with the server quote, and 422 ITEM_NOT_IN_VERSION for removed items (ADR 030 item 2)', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $this->sell($this->pid, [$this->burger], [cash(20_000)], 11_000)->assertStatus(409)->assertJsonPath('code', 'PRICE_CHANGED')
        ->assertJsonPath('quote.amount_due_centavos', 11_200)->assertJsonPath('quote.profile_version', 1);

    $this->flushSession();
    $this->signInExisting($this->admin);
    $this->patchJson("/api/v1/catalog/products/{$this->world['burger']['id']}", ['base_price_centavos' => 12_000], ['If-Match' => $this->getJson("/api/v1/catalog/products/{$this->world['burger']['id']}")->json('data.etag')])->assertOk();
    $this->placeItems($this->getJson("/api/v1/catalog/profiles/{$this->pid}")->json('data.pages.0') + ['etag' => $this->world['page']['etag']], [['product_id' => $this->world['burger']['id']]]);
    $this->publish($this->pid)->assertCreated();

    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->sell($this->pid, [$this->burger], [cash(20_000)], 11_200)->assertStatus(409)->assertJsonPath('quote.amount_due_centavos', 12_000)
        ->assertJsonPath('quote.profile_version', 2);
    $this->sell($this->pid, [$this->fries], [cash(20_000)], 10_000)->assertStatus(422)->assertJsonPath('code', 'ITEM_NOT_IN_VERSION')
        ->assertJsonValidationErrors('lines.0.product_id');
    $this->sell($this->pid, [$this->burger], [cash(20_000)], 12_000)->assertCreated()->assertJsonPath('data.lines.0.unit_price_centavos', 12_000);
});

it('applies the statutory discount with an encrypted reference shown as its last 4 characters (ADR 030 item 11)', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $line = ['discount_code' => 'T_SCPWD'] + $this->burger;

    $this->sell($this->pid, [$line], [cash(8_000)], 8_000)->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_REFERENCE_REQUIRED');
    $this->sell($this->pid, [['discount_code' => 'T_EMP'] + $this->burger], [cash(20_000)], 9_520)->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_NOT_ALLOWED');
    $this->sell($this->pid, [['discount_code' => 'NOPE'] + $this->burger], [cash(20_000)], 9_520)->assertStatus(422)->assertJsonPath('code', 'DISCOUNT_NOT_ALLOWED');
    $this->sell($this->pid, [['reference' => '4111 1111 1111 1111'] + $line], [cash(8_000)], 8_000)->assertStatus(422)->assertJsonPath('code', 'PAN_DETECTED');

    $sale = $this->sell($this->pid, [['reference' => 'OSCA-0012345'] + $line, ['discount_code' => 'T_SENIOR'] + $this->fries], [cash(20_000)], 8_000 + 7_000)->assertCreated()
        ->assertJsonPath('data.lines.0.discount_centavos', 3_200)->assertJsonPath('data.lines.0.vat_exempt', true)
        ->assertJsonPath('data.lines.0.reference_masked', '••••2345')->assertJsonPath('data.lines.1.reference_masked', null)
        ->assertJsonPath('data.signature_lines', true)->assertJsonPath('data.totals.vat_exempt_sales_centavos', 8_000)->json('data');

    $stored = DB::table('pos_sale_lines')->where('line_no', 1)->value('discount_reference_enc');
    expect($stored)->not->toContain('0012345')->and(Crypt::decryptString($stored))->toBe('OSCA-0012345')
        ->and(json_encode($sale))->not->toContain('0012345');
});

it('takes card and e-wallet payments with only brand, last 4 and references, never a card number (ADR 030 item 12)', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $card = ['method' => 'CARD_EXTERNAL', 'amount_centavos' => 10_000, 'reference_no' => 'APP123', 'card_brand' => 'Visa', 'card_last4' => '4242'];
    $wallet = ['method' => 'EWALLET_EXTERNAL', 'amount_centavos' => 1_200, 'provider' => 'GCash', 'reference_no' => 'GC-778899'];

    $this->sell($this->pid, [$this->burger], [array_diff_key($card, ['reference_no' => 1]), cash(1_200)], 11_200)->assertStatus(422)->assertJsonValidationErrors('payments.0.reference_no');
    $this->sell($this->pid, [$this->burger], [['card_last4' => '42a2'] + $card, cash(1_200)], 11_200)->assertStatus(422)->assertJsonValidationErrors('payments.0.card_last4');
    $this->sell($this->pid, [$this->burger], [$card, array_diff_key($wallet, ['provider' => 1])], 11_200)->assertStatus(422)->assertJsonValidationErrors('payments.1.provider');
    $this->sell($this->pid, [$this->burger], [['reference_no' => '4111-1111-1111-1111'] + $card, cash(1_200)], 11_200)->assertStatus(422)->assertJsonPath('code', 'PAN_DETECTED');
    $this->sell($this->pid, [$this->burger], [cash(11_200) + ['card_brand' => 'Visa']], 11_200)->assertStatus(422)->assertJsonValidationErrors('payments.0.card_brand');
    $this->sell($this->pid, [$this->burger], [$card + ['card_number' => '4242424242424242'], cash(1_200)], 11_200)->assertStatus(422);

    $this->sell($this->pid, [$this->burger], [$card, $wallet], 11_200)->assertCreated()
        ->assertJsonPath('data.payments.0.card_last4', '4242')->assertJsonPath('data.payments.1.provider', 'GCash')->assertJsonPath('data.totals.change_centavos', 0);
    expect(DB::table('pos_cash_movements')->count())->toBe(0);
});

it('refuses a payment method the profile does not take', function (): void {
    $this->flushSession();
    $this->signInExisting($this->admin);
    ['profile' => $cashOnly] = $this->publishedProfile();
    $t03 = $this->posTerminal([$this->cashier], $cashOnly['id'], ['code' => 'T03']);
    $item = $this->published['product']['id'];

    $this->atTerminal($this->cashier, $t03['id']);
    $this->openShift();
    $this->sell($cashOnly['id'], [['product_id' => $item, 'qty' => 1]], [['method' => 'CARD_EXTERNAL', 'amount_centavos' => 9_130, 'reference_no' => 'X1']], 9_130)
        ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_INVALID');
    $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertStatus(422)->assertJsonPath('code', 'PROFILE_NOT_AVAILABLE');
});

it('needs the cashier\'s own open shift on the session terminal', function (): void {
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertStatus(409)->assertJsonPath('code', 'NO_OPEN_SHIFT');
    $this->postJson('/api/v1/pos/sales', ['profile_id' => $this->pid, 'lines' => [$this->burger], 'payments' => [cash(11_200)], 'expected_amount_due_centavos' => 11_200])
        ->assertStatus(428);

    $this->atTerminal($this->supervisor, $this->t01['id']);
    $this->openShift();
    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertForbidden();
});

it('shows sales and receipts to the terminal\'s cashiers and to reports.sales only, and audits reprints: BOLA', function (): void {
    $this->atTerminal($this->other, $this->t02['id']);
    $this->openShift();
    $t02Sale = $this->sell($this->pid, [$this->fries], [cash(10_000)], 10_000)->json('data.sale_id');

    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $sale = $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->json('data.sale_id');
    $this->sell($this->pid, [$this->fries], [cash(10_000)], 10_000);

    $this->getJson("/api/v1/pos/sales/{$t02Sale}")->assertNotFound()->assertJsonPath('code', 'SALE_NOT_FOUND');
    $this->getJson("/api/v1/pos/sales/{$t02Sale}/receipt")->assertNotFound();
    $this->getJson("/api/v1/pos/sales/{$sale}")->assertOk()->assertJsonPath('data.receipt_no', 'T01-00000001');
    $this->getJson('/api/v1/pos/sales')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.receipt_no', 'T01-00000002')->assertJsonPath('meta.page.total', 2);
    $this->getJson('/api/v1/pos/sales?q=01')->assertJsonCount(1, 'data')->assertJsonPath('data.0.receipt_no', 'T01-00000001');
    $this->getJson('/api/v1/pos/sales?q=t01-00000002')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/pos/sales?filter[terminal]='.$this->t02['id'])->assertStatus(400);
    $this->getJson('/api/v1/pos/sales?filter[from]=yesterday')->assertStatus(400);
    $this->getJson("/api/v1/pos/sales/{$sale}/receipt?reprint=1")->assertOk()->assertJsonPath('data.reprint', true);
    expect(DB::table('aud_logs')->where('action', 'pos.receipt.reprinted')->count())->toBe(1);

    $this->flushSession();
    $this->signInExisting($this->supervisor); // reports.sales without reports.sales_all, assigned to T01 only (ADR 035 item 10)
    $this->getJson("/api/v1/pos/sales/{$t02Sale}")->assertNotFound();
    $this->getJson("/api/v1/pos/sales/{$t02Sale}/receipt")->assertNotFound();
    $this->getJson("/api/v1/pos/sales/{$sale}")->assertOk();
    $this->getJson('/api/v1/pos/sales')->assertJsonPath('meta.page.total', 2);
    $this->getJson('/api/v1/pos/sales?filter[terminal]='.$this->t02['id'])->assertForbidden()->assertJsonPath('code', 'TERMINAL_OUT_OF_SCOPE');
    $this->getJson('/api/v1/pos/sales?filter[from]=2000-01-01T00:00:00Z&filter[to]=2000-01-02T00:00:00Z')->assertJsonCount(0, 'data');

    $this->flushSession();
    $this->signInExisting($this->makeUser(['ADMIN'])); // reports.sales_all: every terminal
    $this->getJson("/api/v1/pos/sales/{$t02Sale}")->assertOk();
    $this->getJson('/api/v1/pos/sales?filter[terminal]='.$this->t02['id'])->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/pos/sales')->assertJsonPath('meta.page.total', 3);

    $this->flushSession();
    $this->signInExisting($this->makeUser(['HR']));
    $this->getJson("/api/v1/pos/sales/{$sale}")->assertForbidden();
});

it('prints the permit details only when bir_accredited is on with every permit field entered', function (): void {
    $this->satisfyReauth();
    $etag = $this->getJson('/api/v1/settings/pos')->json('data.etag') ?? $this->getJson('/api/v1/settings/pos')->headers->get('ETag');
    $this->patchJson('/api/v1/settings/pos', ['values' => ['bir_accredited' => true, 'ptu_number' => 'PTU-1']], ['If-Match' => $etag])->assertOk();

    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->openShift();
    $sale = $this->sell($this->pid, [$this->burger], [cash(11_200)], 11_200)->assertJsonPath('data.legal.official', false)->json('data.sale_id');

    $this->flushSession();
    $this->signInExisting($this->admin);
    $this->satisfyReauth();
    $etag = $this->getJson('/api/v1/settings/pos')->headers->get('ETag');
    $this->patchJson('/api/v1/settings/pos', ['values' => ['accreditation_number' => 'ACC-2', 'min' => 'MIN-3', 'serial_number' => 'SN-4']], ['If-Match' => $etag])->assertOk();

    $this->atTerminal($this->cashier, $this->t01['id']);
    $this->getJson("/api/v1/pos/sales/{$sale}/receipt")->assertJsonPath('data.legal.official', true)->assertJsonPath('data.legal.text', null)
        ->assertJsonPath('data.legal.ptu_number', 'PTU-1')->assertJsonPath('data.legal.serial_number', 'SN-4');
});
