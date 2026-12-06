import { afterEach, describe, expect, it } from 'vitest';
import { buttonNamed, fakeBackend, flush, problem, submit, typeInto } from '../account/test-support.js';
import { createRegisterPage } from './register-page.js';

const T1 = { id: '01KB0TE0000000000000000001', code: 'T01', name: 'Front', location: null };
const T2 = { id: '01KB0TE0000000000000000002', code: 'T02', name: 'Back', location: null };
const CASHIER = { id: '01KB0US0000000000000000001', display_name: 'Cash One' };
const SHIFT = {
  id: '01KB0SH0000000000000000001',
  terminal: { id: T1.id, code: 'T01' },
  cashier: CASHIER,
  status: 'open',
  opened_at: '2026-12-02T00:00:00.000Z',
  opening_float_centavos: 200_000,
  cash: { opening_float_centavos: 200_000, expected_centavos: 200_000 },
};
const BURGER = {
  product_id: '01KB0PD0000000000000000001',
  type: 'item',
  sku: 'BRG',
  barcode: '4800000000017',
  name: 'Burger',
  has_image: false,
  active: true,
  price_centavos: 11_200,
  bundle_discount_ppm: null,
  discount_eligible: true,
  tile_color: null,
  attributes: null,
  modifier_groups: [],
  components: [],
};
const FRIES = {
  ...BURGER,
  product_id: '01KB0PD0000000000000000002',
  sku: 'FRY',
  barcode: '4800000000024',
  name: 'Fries',
  price_centavos: 5_000,
};
const PAGE = {
  id: '01KB0PG0000000000000000001',
  name: 'Meals',
  layout: { columns: 4, tile_size: 'M', show_images: false, show_prices: true },
  items: [BURGER, FRIES],
};

/** @param {number} version @param {number} burgerPrice */
function layout(version = 1, burgerPrice = 11_200) {
  return {
    terminal: T1,
    profiles: [
      {
        id: '01KB0PR0000000000000000001',
        name: 'Food',
        version,
        is_default: true,
        snapshot: {
          profile: {
            id: '01KB0PR0000000000000000001',
            tax_mode: 'vat_inclusive',
            vat_ppm: 120_000,
            payment_methods: ['CASH', 'CARD_EXTERNAL'],
            attribute_schema: [],
          },
          discount_types: [
            {
              id: 'd1',
              code: 'SENIOR',
              name: 'Senior',
              kind: 'statutory_senior_pwd',
              rate_ppm: 200_000,
              requires_reference: true,
              active: true,
            },
          ],
          pages: [{ ...PAGE, items: [{ ...BURGER, price_centavos: burgerPrice }, FRIES] }],
        },
      },
    ],
  };
}

const selling = { terminals: [T1], terminal: T1, shift: SHIFT, own_shift: { id: SHIFT.id, terminal_code: 'T01' } };

function memoryStorage() {
  const data = new Map();
  return {
    data,
    getItem: (/** @type {string} */ k) => data.get(k) ?? null,
    setItem: (/** @type {string} */ k, /** @type {string} */ v) => void data.set(k, v),
    removeItem: (/** @type {string} */ k) => void data.delete(k),
  };
}

/** @type {{ destroy?: () => void } | null} */
let current = null;

async function renderRegister(
  handlers = {},
  { storage = memoryStorage(), online = true, permissions = ['pos.sell'], search = () => new URLSearchParams() } = {},
) {
  const backend = fakeBackend({
    'GET /pos/context': { body: { data: selling } },
    [`GET /pos/terminals/${T1.id}/layout`]: { body: { data: layout() } },
    ...handlers,
  });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createRegisterPage(() => ({
    api: backend.api,
    session: {
      can: (/** @type {string} */ c) => c.split('|').some((x) => permissions.includes(x)),
      user: () => CASHIER,
    },
    navigate: () => undefined,
    storage,
    online: () => online,
    search,
  }));
  current = page;
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls, page, storage };
}

/** @param {HTMLElement} container @param {string} name */
const tile = (container, name) =>
  /** @type {HTMLButtonElement} */ (
    [...container.querySelectorAll('pos-tile-grid button')].find((b) => (b.textContent ?? '').includes(name))
  );
/** @param {HTMLElement} container @param {string} label */
const total = (container, label) => container.querySelector(`[data-total-of="${label}"]`)?.textContent ?? '';

afterEach(() => {
  current?.destroy?.();
  current = null;
  document.body.replaceChildren();
});

describe('POS register page (spec 09 §8)', () => {
  it('drops the admin shell while it shows and focuses search with F2', async () => {
    const { container, page } = await renderRegister();
    expect(document.documentElement.dataset.layout).toBe('pos');
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'F2', bubbles: true }));
    expect(document.activeElement).toBe(container.querySelector('[data-search]'));
    page.destroy?.();
    expect(document.documentElement.dataset.layout).toBeUndefined();
  });

  it('lets a cashier with several terminals choose one, then binds it to the session', async () => {
    let bound = false;
    const { container, calls } = await renderRegister({
      'GET /pos/context': () => ({
        body: {
          data: bound
            ? { ...selling, shift: null }
            : { terminals: [T1, T2], terminal: null, shift: null, own_shift: null },
        },
      }),
      'POST /pos/context/terminal': () => {
        bound = true;
        return { body: { data: {} } };
      },
    });
    /** @type {HTMLButtonElement} */ (container.querySelector(`[data-terminal="${T2.id}"]`)).click();
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({ terminal_id: T2.id });
    expect(container.querySelector('pos-shift-open')).not.toBeNull();
  });

  it('binds the terminal named in ?terminal= once, for the cashier view from the terminal list', async () => {
    const { container, calls } = await renderRegister(
      {
        'POST /pos/context/terminal': {
          body: { data: { terminals: [T1, T2], terminal: T2, shift: null, own_shift: null } },
        },
      },
      { search: () => new URLSearchParams({ terminal: T2.id }) },
    );

    expect(calls.find((c) => c.path === '/pos/context/terminal')?.body).toEqual({ terminal_id: T2.id });
    expect(calls.some((c) => c.path === '/pos/context')).toBe(false);
    expect(container.querySelector('pos-shift-open')).not.toBeNull();
  });

  it('opens a shift with the opening float in centavos', async () => {
    let open = false;
    const { container, calls } = await renderRegister({
      'GET /pos/context': () => ({ body: { data: open ? selling : { ...selling, shift: null, own_shift: null } } }),
      'POST /pos/shifts': () => {
        open = true;
        return { status: 201, body: { data: SHIFT } };
      },
    });
    const form = /** @type {HTMLFormElement} */ (container.querySelector('pos-shift-open form'));
    typeInto(/** @type {HTMLInputElement} */ (form.elements.namedItem('float')), '2,000.00');
    submit(form);
    await flush();
    expect(calls.find((c) => c.path === '/pos/shifts')?.body).toEqual({ opening_float_centavos: 200_000 });
    expect(container.querySelector('pos-cart')).not.toBeNull();
  });

  it('adds by tile and by barcode, derives the totals, and typing qty 12 gives 12', async () => {
    const { container } = await renderRegister();
    tile(container, 'Burger').click();
    const search = /** @type {HTMLInputElement} */ (container.querySelector('[data-search]'));
    search.value = '4800000000024';
    search.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    await flush();
    expect(total(container, 'Total')).toBe('₱162.00');
    const qty = /** @type {HTMLInputElement} */ (container.querySelector('pos-cart-line [data-qty]'));
    typeInto(qty, '12');
    await flush();
    expect(total(container, 'Total')).toBe('₱1,394.00');
    expect(/** @type {HTMLInputElement} */ (container.querySelector('pos-cart-line [data-qty]')).value).toBe('12');
  });

  it('completes a cash sale once, however often Complete is pressed, and shows the receipt', async () => {
    let posts = 0;
    const receipt = {
      sale_id: 'S1',
      receipt_no: 'T01-00000001',
      reprint: false,
      status: 'completed',
      completed_at: '2026-12-02T01:00:00.000Z',
      terminal_code: 'T01',
      cashier_name: 'Cash One',
      company: { legal_name: 'Demo Store Inc.', tin: '000-000-000-000' },
      header: null,
      footer: 'Thank you!',
      tax_mode: 'vat_inclusive',
      vat_ppm: 120_000,
      lines: [
        {
          line_no: 1,
          name: 'Burger',
          attributes: [],
          modifiers: [],
          unit_price_centavos: 11_200,
          qty: 1,
          line_gross_centavos: 11_200,
          discount_code: null,
          discount_centavos: 0,
          line_net_centavos: 11_200,
          refunded_qty: 0,
          reference_masked: null,
        },
      ],
      totals: {
        total_qty: 1,
        gross_total_centavos: 11_200,
        discount_total_centavos: 0,
        amount_due_centavos: 11_200,
        vatable_sales_centavos: 10_000,
        vat_amount_centavos: 1_200,
        vat_exempt_sales_centavos: 0,
        paid_total_centavos: 20_000,
        change_centavos: 8_800,
      },
      payments: [{ method: 'CASH', amount_centavos: 20_000 }],
      signature_lines: false,
      legal: { official: false, text: 'This is not an official receipt.' },
    };
    const { container, calls, storage } = await renderRegister({
      'POST /pos/sales': () => {
        posts += 1;
        return { status: 201, body: { data: receipt } };
      },
    });
    tile(container, 'Burger').click();
    await flush();
    typeInto(/** @type {HTMLInputElement} */ (container.querySelector('pos-cash-keypad input')), '200');
    await flush();
    const complete = /** @type {HTMLButtonElement} */ (container.querySelector('[data-complete]'));
    expect(complete.disabled).toBe(false);
    expect(container.querySelector('[data-change]')?.textContent).toBe('₱88.00');
    complete.click();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'F8', bubbles: true }));
    await flush();
    expect(posts).toBe(1);
    const sale = /** @type {any} */ (calls.find((c) => c.path === '/pos/sales'));
    expect(sale.headers['Idempotency-Key']).toMatch(/.{16,}/);
    expect(sale.body).toMatchObject({
      expected_amount_due_centavos: 11_200,
      payments: [{ method: 'CASH', amount_centavos: 20_000 }],
    });
    expect(sale.body.lines[0]).toMatchObject({ product_id: BURGER.product_id, qty: 1 });
    expect(document.querySelector('app-modal pos-receipt')?.textContent).toContain('T01-00000001');
    expect(document.querySelector('app-modal')?.textContent).toContain('₱88.00');
    expect(JSON.parse([...storage.data.values()][0]).lines).toEqual([]);
  });

  it('reuses the Idempotency-Key when the network fails, so a retry cannot charge twice', async () => {
    const keys = /** @type {string[]} */ ([]);
    let fail = true;
    const { container, calls } = await renderRegister({
      'POST /pos/sales': (/** @type {any} */ call) => {
        keys.push(call.headers['Idempotency-Key']);
        if (fail) {
          fail = false;
          return { status: 503, body: { code: 'SERVICE_UNAVAILABLE', title: 'Unavailable' } };
        }
        return {
          status: 201,
          body: { data: { receipt_no: 'T01-00000001', totals: { change_centavos: 0 }, lines: [], payments: [] } },
        };
      },
    });
    tile(container, 'Burger').click();
    typeInto(/** @type {HTMLInputElement} */ (container.querySelector('pos-cash-keypad input')), '112');
    await flush();
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-complete]')).click();
    await flush();
    expect(container.querySelector('[data-page-alert]')?.hasAttribute('hidden')).toBe(false);
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-complete]')).click();
    await flush();
    expect(calls.filter((c) => c.path === '/pos/sales').length).toBeGreaterThanOrEqual(2);
    expect(new Set(keys).size).toBe(1);
  });

  it('on 409 PRICE_CHANGED reloads the layout, re-prices the cart and says what the new total is', async () => {
    let version = 1;
    const { container } = await renderRegister({
      [`GET /pos/terminals/${T1.id}/layout`]: () => ({ body: { data: version === 1 ? layout() : layout(2, 12_000) } }),
      'POST /pos/sales': () => {
        version = 2;
        const conflict = problem('PRICE_CHANGED', 'The prices changed.', 409);
        return { ...conflict, body: { ...conflict.body, status: 409, quote: { amount_due_centavos: 12_000 } } };
      },
    });
    tile(container, 'Burger').click();
    typeInto(/** @type {HTMLInputElement} */ (container.querySelector('pos-cash-keypad input')), '200');
    await flush();
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-complete]')).click();
    await flush();
    expect(container.querySelector('[data-page-alert]')?.textContent).toContain('₱120.00');
    expect(total(container, 'Total')).toBe('₱120.00');
  });

  it('keeps the cart through a reload, without discount references', async () => {
    const storage = memoryStorage();
    const first = await renderRegister({}, { storage });
    tile(first.container, 'Fries').click();
    await flush();
    first.page.destroy?.();
    document.body.replaceChildren();
    const second = await renderRegister({}, { storage });
    expect(total(second.container, 'Total')).toBe('₱50.00');
    expect([...storage.data.values()].join()).not.toContain('reference":"');
  });

  it('shows the offline banner and blocks Complete while the network is down', async () => {
    const { container } = await renderRegister();
    tile(container, 'Burger').click();
    typeInto(/** @type {HTMLInputElement} */ (container.querySelector('pos-cash-keypad input')), '200');
    window.dispatchEvent(new Event('offline'));
    await flush();
    expect(container.querySelector('[data-offline]')?.hasAttribute('hidden')).toBe(false);
    expect(/** @type {HTMLButtonElement} */ (container.querySelector('[data-complete]')).disabled).toBe(true);
    expect(container.querySelector('pos-terminal-header')?.textContent).toContain('Offline');
  });

  it('applies the Senior discount with its ID number through the discount dialog', async () => {
    const { container } = await renderRegister();
    tile(container, 'Burger').click();
    await flush();
    buttonNamed(container, 'Discount')?.click();
    await flush();
    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    const senior = /** @type {HTMLInputElement} */ (modal.querySelector('input[value="SENIOR"]'));
    senior.checked = true;
    senior.dispatchEvent(new Event('change', { bubbles: true }));
    typeInto(/** @type {HTMLInputElement} */ (modal.querySelector('[name="reference"]')), 'SC-123');
    buttonNamed(modal, 'Apply')?.click();
    await flush();
    // ₱112.00 → VAT-exclusive ₱100.00, less 20% = ₱80.00.
    expect(total(container, 'Total')).toBe('₱80.00');
    expect(container.querySelector('pos-cart-line')?.textContent).toContain('SENIOR');
  });
});
