import { afterEach, describe, expect, it } from 'vitest';
import { buttonNamed, fakeBackend, flush, typeInto } from '../../modules/account/test-support.js';
import { voidSale } from '../../modules/sales/sales-lookup.js';
import './pos-cash-keypad.js';
import './pos-payment-panel.js';
import { receiptContent } from './pos-receipt.js';
import { closeShiftDialog } from './pos-shift-close.js';

afterEach(() => document.body.replaceChildren());

/** @param {string} tag */
function mount(tag) {
  const el = /** @type {any} */ (document.createElement(tag));
  document.body.append(el);
  return el;
}

/** @param {HTMLElement} root @param {string} name @param {string} value */
const fill = (root, name, value) =>
  typeInto(/** @type {HTMLInputElement} */ (root.querySelector(`[name="${name}"]`)), value);

describe('<pos-cash-keypad>', () => {
  it('builds the amount from keys and quick amounts, and reports centavos', () => {
    const keypad = mount('pos-cash-keypad');
    /** @type {number[]} */
    const seen = [];
    keypad.addEventListener('pos-keypad-change', (/** @type {any} */ e) => seen.push(e.detail.centavos));
    for (const key of ['5', '00', '.', '2', '5'])
      /** @type {HTMLElement} */ (keypad.querySelector(`[data-key="${key}"]`)).click();
    expect(seen.at(-1)).toBe(50_025);
    keypad.quick = [19_920, 20_000];
    expect(keypad.querySelector('[data-amount]')?.getAttribute('aria-label')).toBe('Exact amount ₱199.20');
    /** @type {HTMLElement} */ (keypad.querySelectorAll('[data-amount]')[1]).click();
    expect(seen.at(-1)).toBe(20_000);
    /** @type {HTMLElement} */ (keypad.querySelector('[data-key="clear"]')).click();
    expect(seen.at(-1)).toBe(0);
  });
});

describe('<pos-payment-panel>', () => {
  const view = {
    due: 16_200,
    methods: ['CASH', 'CARD_EXTERNAL', 'EWALLET_EXTERNAL'],
    payments: [],
    summary: null,
    error: null,
    busy: false,
    canComplete: false,
  };

  it('takes a card payment as brand, last 4 and approval code only, defaulting to what is left to pay', () => {
    const panel = mount('pos-payment-panel');
    panel.view = view;
    /** @type {any[]} */
    const added = [];
    panel.addEventListener('pos-payment-add', (/** @type {any} */ e) => added.push(e.detail.payment));
    buttonNamed(panel, 'Card')?.click();
    const form = /** @type {HTMLFormElement} */ (panel.querySelector('[data-noncash]'));
    expect(form.hidden).toBe(false);
    expect(/** @type {HTMLInputElement} */ (form.elements.namedItem('amount')).value).toBe('162.00');
    fill(form, 'card_last4', '42424');
    fill(form, 'reference_no', 'APP-77');
    form.dispatchEvent(new Event('submit', { cancelable: true }));
    expect(added).toEqual([]);
    expect(form.querySelector('app-form-field[error]')?.getAttribute('error')).toBe('Enter exactly 4 digits.');
    fill(form, 'amount', '100');
    fill(form, 'card_last4', '4242');
    form.dispatchEvent(new Event('submit', { cancelable: true }));
    expect(added).toEqual([
      {
        method: 'CARD_EXTERNAL',
        amount_centavos: 10_000,
        reference_no: 'APP-77',
        card_brand: 'Visa',
        card_last4: '4242',
      },
    ]);
  });

  it('shows what is still to pay, the change once paid, and keeps Complete disabled until it can complete', () => {
    const panel = mount('pos-payment-panel');
    panel.view = {
      ...view,
      payments: [
        { method: 'CARD_EXTERNAL', amount_centavos: 10_000, card_brand: 'Visa', card_last4: '4242', reference_no: 'A' },
      ],
    };
    expect(panel.querySelector('[data-change-label]')?.textContent).toBe('Still to pay');
    expect(panel.querySelector('[data-change]')?.textContent).toBe('₱62.00');
    expect(panel.querySelector('[data-tenders] button')?.getAttribute('aria-label')).toBe(
      'Remove Card Visa •••• 4242 payment of ₱100.00',
    );
    expect(/** @type {HTMLButtonElement} */ (panel.querySelector('[data-complete]')).disabled).toBe(true);
    panel.view = {
      ...view,
      summary: {
        paid_cash_centavos: 10_000,
        paid_noncash_centavos: 10_000,
        paid_total_centavos: 20_000,
        change_centavos: 3_800,
      },
      canComplete: true,
    };
    expect(panel.querySelector('[data-change]')?.textContent).toBe('₱38.00');
    expect(panel.querySelector('[data-complete]')?.textContent?.trim()).toBe('Complete sale ₱162.00');
  });
});

describe('receipt', () => {
  const receipt = {
    receipt_no: 'T01-00000007',
    reprint: true,
    status: 'completed',
    completed_at: '2026-12-02T02:30:00.000Z',
    terminal_code: 'T01',
    cashier_name: 'Cash One',
    company: {
      legal_name: 'Demo Store Inc.',
      trade_name: 'Demo Burgers',
      address: '1 Test St',
      tin: '000-111-222-000',
    },
    header: 'Welcome',
    footer: 'Thank you!',
    tax_mode: 'vat_inclusive',
    vat_ppm: 120_000,
    lines: [
      {
        line_no: 1,
        name: 'Burger',
        attributes: [{ label: 'Size', value: 'Large' }],
        modifiers: [{ name: 'Cheese', price_delta_centavos: 1_500 }],
        unit_price_centavos: 12_700,
        qty: 1,
        line_gross_centavos: 12_700,
        discount_code: 'SENIOR',
        discount_centavos: 3_629,
        line_net_centavos: 9_071,
        reference_masked: '••••1234',
        refunded_qty: 0,
      },
    ],
    totals: {
      gross_total_centavos: 12_700,
      discount_total_centavos: 3_629,
      amount_due_centavos: 9_071,
      vatable_sales_centavos: 0,
      vat_amount_centavos: 0,
      vat_exempt_sales_centavos: 9_071,
      change_centavos: 929,
    },
    payments: [{ method: 'CASH', amount_centavos: 10_000 }],
    signature_lines: true,
    legal: { official: false, text: 'This is not an official receipt.' },
  };

  it('prints everything spec 09 §8 lists, masks the reference and marks a reprint', () => {
    const el = document.createElement('div');
    el.append(receiptContent(receipt, 80));
    const text = el.textContent ?? '';
    for (const part of [
      'REPRINT',
      'Demo Burgers',
      'Demo Store Inc.',
      'TIN 000-111-222-000',
      'Welcome',
      'T01-00000007',
      'Cash One',
      'Size: Large',
      '+ Cheese 15.00',
      '1 × 127.00',
      'SENIOR ••••1234',
      '-36.29',
      'TOTAL',
      '90.71',
      'VAT-exempt sales',
      'Change',
      '9.29',
      'Signature',
      'Thank you!',
      'This is not an official receipt.',
    ]) {
      expect(text).toContain(part);
    }
    expect(el.querySelector('.receipt--80')).not.toBeNull();
    expect(text).not.toContain('1234 ');
  });
});

describe('closing a shift', () => {
  it('sends the count with an Idempotency-Key and, over the limit, asks a supervisor and retries', async () => {
    let attempts = 0;
    const { api, calls } = fakeBackend({
      'POST /pos/shifts/S1/close': (/** @type {any} */ call) => {
        attempts += 1;
        if (!call.body.authorization_id) {
          return {
            status: 422,
            body: {
              code: 'VARIANCE_NEEDS_AUTHORIZATION',
              title: 'Over the limit',
              errors: { authorization_id: ['Ask a supervisor.'] },
            },
          };
        }
        return { body: { data: { shift: { variance_centavos: -20_000 }, reading: { type: 'Z', data: {} } } } };
      },
      'POST /pos/authorizations': { status: 201, body: { data: { id: 'AUTH1', action: 'variance' } } },
    });
    const done = closeShiftDialog(api, { shift: { id: 'S1', cash: { expected_centavos: 220_000 } }, byOther: false });
    await flush();
    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    fill(modal, 'd-100000', '2');
    expect(modal.querySelector('[data-variance]')?.textContent).toBe('-₱200.00');
    fill(modal, 'note', 'Short by 200');
    buttonNamed(modal, 'Close shift')?.click();
    await flush();
    const supervisor = /** @type {HTMLElement} */ ([...document.querySelectorAll('app-modal')].at(-1));
    fill(supervisor, 'username', 'sup.reyes');
    fill(supervisor, 'password', 'a long synthetic password');
    buttonNamed(supervisor, 'Approve')?.click();
    await flush();
    const result = await done;
    expect(result?.shift.variance_centavos).toBe(-20_000);
    expect(attempts).toBe(2);
    const closes = calls.filter((c) => c.path === '/pos/shifts/S1/close');
    expect(closes[1].body.authorization_id).toBe('AUTH1');
    expect(closes[1].body.counts).toContainEqual({ denomination_centavos: 100_000, count: 2 });
    expect(closes[1].body.note).toBe('Short by 200');
    expect(closes.every((c) => c.headers['Idempotency-Key'])).toBe(true);
    expect(calls.find((c) => c.path === '/pos/authorizations')?.body).toMatchObject({
      action: 'variance',
      shift_id: 'S1',
      username: 'sup.reyes',
    });
  });
});

describe('voiding a sale', () => {
  it('needs a reason and a supervisor approval, then posts the void with it', async () => {
    const { api, calls } = fakeBackend({
      'POST /pos/authorizations': { status: 201, body: { data: { id: 'AUTH9', action: 'void' } } },
      'POST /pos/sales/SALE1/void': { body: { data: { receipt_no: 'T01-00000003', status: 'voided' } } },
    });
    const done = voidSale(api, 'SALE1');
    await flush();
    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    buttonNamed(modal, 'Void sale')?.click();
    await flush();
    expect(modal.querySelector('app-form-field[error]')).not.toBeNull();
    fill(modal, 'reason', 'Wrong items rung up');
    buttonNamed(modal, 'Void sale')?.click();
    await flush();
    const supervisor = /** @type {HTMLElement} */ ([...document.querySelectorAll('app-modal')].at(-1));
    fill(supervisor, 'username', 'sup.reyes');
    fill(supervisor, 'password', 'a long synthetic password');
    buttonNamed(supervisor, 'Approve')?.click();
    await flush();
    expect((await done)?.status).toBe('voided');
    expect(calls.find((c) => c.path === '/pos/sales/SALE1/void')?.body).toEqual({
      reason: 'Wrong items rung up',
      authorization_id: 'AUTH9',
    });
  });
});
