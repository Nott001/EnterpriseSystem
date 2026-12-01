// @ts-check
import { describe, expect, it } from 'vitest';
import { SaleRuleError } from './calc/sale-calculator.js';
import {
  addItem,
  applyDiscountToAll,
  cartTotals,
  addPayment,
  clearCart,
  removePayment,
  reset,
  emptyCart,
  removeLine,
  restoreCart,
  serializeCart,
  setDiscount,
  setPayments,
  setQty,
  stepQty,
  toRequest,
} from './cart-store.js';

const PROFILE = {
  profileId: 'P1',
  profileVersion: 3,
  taxMode: /** @type {const} */ ('vat_inclusive'),
  vatPpm: 120_000,
};
/** @type {import('./cart-store.js').TileItem} */
const BURGER = {
  productId: 'BURGER',
  pageId: 'MEALS',
  sku: 'B',
  name: 'Burger',
  kind: 'item',
  priceCentavos: 11_200,
  discountEligible: true,
  bundleDiscountPpm: null,
};
/** @type {import('./cart-store.js').TileItem} */
const COMBO = {
  productId: 'COMBO',
  pageId: 'MEALS',
  sku: 'C',
  name: 'Combo',
  kind: 'bundle',
  priceCentavos: 20_000,
  discountEligible: false,
  bundleDiscountPpm: 100_000,
};
const CHEESE = { optionId: 'CHEESE', name: 'Cheese', deltaCentavos: 1_500 };
const BACON = { optionId: 'BACON', name: 'Bacon', deltaCentavos: 2_500 };
const SENIOR = {
  code: 'SENIOR',
  kind: /** @type {const} */ ('percent_line'),
  rate_ppm: 300_000,
  requires_reference: false,
};
const STATUTORY = {
  code: 'SC',
  kind: /** @type {const} */ ('statutory_senior_pwd'),
  rate_ppm: 200_000,
  requires_reference: true,
};

describe('cart store', () => {
  it('merges taps of the same product, subpage and modifiers, in any modifier order', () => {
    let cart = emptyCart(PROFILE);
    cart = addItem(cart, BURGER, [CHEESE, BACON]);
    cart = addItem(cart, BURGER, [BACON, CHEESE]);
    cart = addItem(cart, BURGER);
    cart = addItem(cart, { ...BURGER, pageId: 'DRINKS' });
    expect(cart.lines.map((l) => l.qty)).toEqual([2, 1, 1]);
    expect(cartTotals(cart).totals?.amount_due_centavos).toBe(2 * 15_200 + 2 * 11_200);
  });

  it('keeps a discounted line apart from new taps and drops references a type does not need', () => {
    let cart = addItem(emptyCart(PROFILE), BURGER);
    cart = setDiscount(cart, cart.lines[0].key, SENIOR, 'ignored');
    cart = addItem(cart, BURGER);
    expect(cart.lines).toHaveLength(2);
    expect(cart.lines[0].reference).toBeNull();
    cart = setDiscount(cart, cart.lines[1].key, STATUTORY, '  OSCA-1  ');
    expect(cart.lines[1].reference).toBe('OSCA-1');
    cart = setDiscount(addItem(cart, BURGER), cart.lines[0].key, null);
    expect(cart.lines.map((l) => [l.qty, l.discount?.code ?? null])).toEqual([
      [1, 'SC'],
      [2, null],
    ]);
  });

  it('refuses out-of-range quantities and ineligible discounts without changing the cart', () => {
    const cart = addItem(addItem(emptyCart(PROFILE), BURGER), COMBO);
    const [burger, combo] = cart.lines;
    expect(() => setQty(cart, burger.key, 0)).toThrow(SaleRuleError);
    expect(() => setQty(cart, burger.key, 10_000)).toThrow(/1 to 9999/);
    expect(() => stepQty(cart, burger.key, -1)).toThrow(SaleRuleError);
    expect(() => setDiscount(cart, combo.key, SENIOR)).toThrow(/can't take/);
    expect(applyDiscountToAll(cart, SENIOR).lines.map((l) => l.discount?.code ?? null)).toEqual(['SENIOR', null]);
    expect(cart.lines[0].qty).toBe(1);
  });

  it('reports the first broken rule instead of totals, and payment results when asked', () => {
    let cart = addItem(emptyCart(PROFILE), BURGER);
    cart = setDiscount(cart, cart.lines[0].key, STATUTORY);
    expect(cartTotals(cart).error?.code).toBe('DISCOUNT_REFERENCE_REQUIRED');
    cart = setDiscount(cart, cart.lines[0].key, null);
    cart = setPayments(cart, [{ method: 'CASH', amount_centavos: 20_000 }]);
    expect(cartTotals(cart, true).totals?.payment?.change_centavos).toBe(8_800);
    expect(cartTotals(clearCart(cart))).toEqual({ totals: null, error: null });
  });

  it('builds the sale request the server expects', () => {
    let cart = addItem(emptyCart(PROFILE), BURGER, [CHEESE]);
    cart = setDiscount(cart, cart.lines[0].key, STATUTORY, 'ID-9');
    cart = setPayments(cart, [
      { method: 'CARD_EXTERNAL', amount_centavos: 100, reference_no: 'A1', card_brand: 'Visa' },
    ]);
    expect(toRequest(cart, 9_000)).toEqual({
      profile_id: 'P1',
      profile_version: 3,
      lines: [
        {
          product_id: 'BURGER',
          page_id: 'MEALS',
          modifier_option_ids: ['CHEESE'],
          qty: 1,
          discount_code: 'SC',
          reference: 'ID-9',
        },
      ],
      payments: [{ method: 'CARD_EXTERNAL', amount_centavos: 100, reference_no: 'A1', card_brand: 'Visa' }],
      expected_amount_due_centavos: 9_000,
    });
    expect(toRequest(cart, null)).not.toHaveProperty('payments');
  });

  it('keeps no references in sessionStorage and restores only for the same profile version', () => {
    let cart = addItem(emptyCart(PROFILE), BURGER);
    cart = setDiscount(cart, cart.lines[0].key, STATUTORY, 'OSCA-0012345');
    cart = setPayments(cart, [
      { method: 'EWALLET_EXTERNAL', amount_centavos: 1, provider: 'GCash', reference_no: 'GC-1' },
    ]);
    const text = serializeCart(cart);
    expect(text).not.toContain('0012345');
    expect(text).not.toContain('GC-1');
    expect(restoreCart(text, PROFILE)?.lines[0]).toMatchObject({
      productId: 'BURGER',
      discount: STATUTORY,
      reference: null,
    });
    expect(restoreCart(text, { ...PROFILE, profileVersion: 4 })).toBeNull();
    expect(restoreCart('{broken', PROFILE)).toBeNull();
  });
});

/** Mulberry32, the generator the PHP fixtures use (ADR 030 item 14). @param {number} seed */
function rng(seed) {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

describe('cart store properties (seeded random operation sequences)', () => {
  const SEEDS = [1, 7, 42, 2026, 90210];
  const items = [
    BURGER,
    COMBO,
    { ...BURGER, productId: 'FRIES', pageId: 'SIDES', priceCentavos: 5_000, discountEligible: false },
  ];
  const modifierSets = [[], [CHEESE], [BACON, CHEESE]];
  const discounts = [null, SENIOR, STATUTORY];

  it.each(SEEDS)('keeps every invariant for seed %i', (seed) => {
    const next = rng(seed);
    const pick = (/** @type {any[]} */ list) => list[Math.floor(next() * list.length)];
    let cart = emptyCart(PROFILE);
    for (let step = 0; step < 400; step += 1) {
      const before = cart;
      const key = cart.lines.length ? pick(cart.lines).key : 'none';
      const op = Math.floor(next() * 7);
      try {
        if (op <= 2) cart = addItem(cart, pick(items), pick(modifierSets));
        else if (op === 3) cart = setQty(cart, key, Math.floor(next() * 10_002) - 1);
        else if (op === 4) cart = stepQty(cart, key, next() < 0.5 ? 1 : -1);
        else if (op === 5)
          cart =
            next() < 0.3
              ? removeLine(cart, key)
              : setDiscount(cart, key, pick(discounts), next() < 0.5 ? 'REF-1' : null);
        else cart = applyDiscountToAll(cart, pick(discounts), 'REF-2');
      } catch (e) {
        if (!(e instanceof SaleRuleError)) throw e;
        expect(cart, `seed ${seed} step ${step}: a refused change kept the cart`).toBe(before);
      }

      const plain = cart.lines.filter((l) => l.discount === null);
      const ids = plain.map((l) => [l.productId, l.pageId, ...l.modifiers.map((m) => m.optionId).sort()].join('|'));
      expect(new Set(ids).size, `seed ${seed} step ${step}: duplicate undiscounted lines`).toBe(ids.length);
      expect(
        cart.lines.every((l) => Number.isInteger(l.qty) && l.qty >= 1 && l.qty <= 9999),
        `seed ${seed}: qty range`,
      ).toBe(true);
      expect(
        cart.lines.every((l) => l.kind === 'item' || l.discount === null || l.discount.kind === 'none'),
        `seed ${seed}: bundle discount`,
      ).toBe(true);
      expect(
        cart.lines.every((l) => l.reference === null || l.discount?.requires_reference),
        `seed ${seed}: stray reference`,
      ).toBe(true);

      const { totals, error } = cartTotals(cart);
      if (totals) {
        expect(totals.total_qty).toBe(cart.lines.reduce((sum, l) => sum + l.qty, 0));
        expect(totals.amount_due_centavos).toBe(totals.lines.reduce((sum, l) => sum + l.line_net_centavos, 0));
        expect(totals.vatable_sales_centavos + totals.vat_amount_centavos + totals.vat_exempt_sales_centavos).toBe(
          totals.amount_due_centavos,
        );
      } else if (cart.lines.length) {
        expect(error?.code, `seed ${seed} step ${step}`).toBe('DISCOUNT_REFERENCE_REQUIRED');
      }
      const restored = restoreCart(serializeCart(cart), PROFILE);
      expect(restored?.lines.map((l) => [l.productId, l.qty, l.discount?.code ?? null])).toEqual(
        cart.lines.map((l) => [l.productId, l.qty, l.discount?.code ?? null]),
      );
    }
  });

  it('adds and removes split tenders, at most 5, and reset empties the sale', () => {
    let cart = addItem(emptyCart(PROFILE), BURGER);
    cart = addPayment(cart, {
      method: 'CARD_EXTERNAL',
      amount_centavos: 5_000,
      reference_no: 'A1',
      card_brand: 'Visa',
      card_last4: '4242',
    });
    cart = addPayment(cart, { method: 'CASH', amount_centavos: 10_000 });
    expect(cartTotals(cart, true).totals?.payment?.change_centavos).toBe(3_800);
    expect(removePayment(cart, 0).payments).toEqual([{ method: 'CASH', amount_centavos: 10_000 }]);
    for (let i = 0; i < 3; i++) cart = addPayment(cart, { method: 'CASH', amount_centavos: 1 });
    expect(() => addPayment(cart, { method: 'CASH', amount_centavos: 1 })).toThrow(/at most 5/);
    expect(reset(cart).lines).toEqual([]);
  });
});
