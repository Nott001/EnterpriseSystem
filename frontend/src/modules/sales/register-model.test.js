import { describe, expect, it } from 'vitest';
import {
  DENOMINATIONS,
  countTotal,
  findItems,
  keypadPress,
  keypadValue,
  modifierProblem,
  quickCash,
  repriceCart,
  tileItem,
  tilesForPage,
  usableDiscounts,
} from './register-model.js';

const burger = {
  product_id: '01KB0PD0000000000000000001',
  type: 'item',
  sku: 'BRG-1',
  barcode: '4800000000017',
  name: 'Burger',
  has_image: false,
  active: true,
  price_centavos: 11_200,
  bundle_discount_ppm: null,
  discount_eligible: true,
  tile_color: null,
  attributes: { size: 'Large' },
  modifier_groups: [
    {
      id: '01KB0MG0000000000000000001',
      name: 'Add-ons',
      min_select: 0,
      max_select: 2,
      options: [
        { id: '01KB0MO0000000000000000001', name: 'Cheese', price_delta_centavos: 1_500 },
        { id: '01KB0MO0000000000000000002', name: 'Bacon', price_delta_centavos: 2_500 },
        { id: '01KB0MO0000000000000000003', name: 'Egg', price_delta_centavos: 2_000 },
      ],
    },
  ],
  components: [],
};
const combo = {
  ...burger,
  product_id: '01KB0PD0000000000000000002',
  type: 'bundle',
  sku: 'CMB',
  barcode: null,
  name: 'Combo meal',
  bundle_discount_ppm: 100_000,
  discount_eligible: false,
  modifier_groups: [],
  attributes: null,
};
const fries = {
  ...burger,
  product_id: '01KB0PD0000000000000000003',
  sku: 'FRY',
  barcode: null,
  name: 'Fries',
  price_centavos: 5_000,
  active: false,
  modifier_groups: [],
  attributes: null,
};
const page = { id: '01KB0PG0000000000000000001', name: 'Meals', layout: { columns: 4 }, items: [burger, combo, fries] };
const snapshot = {
  profile: { attribute_schema: [{ key: 'size', label: 'Size', type: 'text', show_on_tile: true }] },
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
    {
      id: 'd2',
      code: 'OLD',
      name: 'Old promo',
      kind: 'percent_line',
      rate_ppm: 100_000,
      requires_reference: false,
      active: false,
    },
  ],
  pages: [
    page,
    {
      id: '01KB0PG0000000000000000002',
      name: 'Drinks',
      items: [
        {
          ...burger,
          product_id: '01KB0PD0000000000000000004',
          sku: 'COLA',
          barcode: '4800000000024',
          name: 'Cola',
          modifier_groups: [],
        },
      ],
    },
  ],
};

describe('register model (spec 09 §8)', () => {
  it('turns a published page into tiles, with tile captions and inactive items disabled', () => {
    const tiles = tilesForPage(page, snapshot.profile.attribute_schema);
    expect(tiles.map((t) => [t.name, t.priceCentavos, t.disabled])).toEqual([
      ['Burger', 11_200, false],
      ['Combo meal', 11_200, false],
      ['Fries', 5_000, true],
    ]);
    expect(tiles[0].captions).toEqual(['Large']);
    expect(tiles[1].badge).toBe('Bundle');
  });

  it('builds the cart item of a tile with its page', () => {
    expect(tileItem(combo, page.id)).toEqual({
      productId: combo.product_id,
      pageId: page.id,
      sku: 'CMB',
      name: 'Combo meal',
      kind: 'bundle',
      priceCentavos: 11_200,
      discountEligible: false,
      bundleDiscountPpm: 100_000,
    });
  });

  it('finds an exact barcode or SKU first, then names containing the text; never inactive items', () => {
    expect(findItems(snapshot, '4800000000024').map((r) => r.item.name)).toEqual(['Cola']);
    expect(findItems(snapshot, 'brg-1').map((r) => r.item.name)).toEqual(['Burger']);
    expect(findItems(snapshot, 'r').map((r) => r.item.name)).toEqual([]);
    expect(findItems(snapshot, 'co').map((r) => r.item.name)).toEqual(['Combo meal', 'Cola']);
    expect(findItems(snapshot, 'fries')).toEqual([]);
    expect(findItems(snapshot, 'co')[1].pageId).toBe('01KB0PG0000000000000000002');
  });

  it('checks modifier choices against each group minimum and maximum', () => {
    const group = burger.modifier_groups[0];
    expect(modifierProblem(burger.modifier_groups, [])).toBeNull();
    expect(
      modifierProblem(
        burger.modifier_groups,
        group.options.map((o) => o.id),
      ),
    ).toBe('Choose at most 2 for Add-ons.');
    const required = [{ ...group, min_select: 1, max_select: 1 }];
    expect(modifierProblem(required, [])).toBe('Choose 1 for Add-ons.');
  });

  it('offers the exact amount and the next 100, 500 and 1,000 peso bills', () => {
    expect(quickCash(19_920)).toEqual([19_920, 20_000, 50_000, 100_000]);
    expect(quickCash(50_000)).toEqual([50_000, 60_000, 100_000]);
    expect(quickCash(0)).toEqual([]);
  });

  it('types an amount on the keypad: digits, 00, a decimal point, backspace and clear', () => {
    let text = '';
    for (const key of ['1', '2', '00', '.', '5']) text = keypadPress(text, key);
    expect(text).toBe('1200.5');
    expect(keypadValue(text)).toBe(120_050);
    expect(keypadPress('1200.50', '5')).toBe('1200.50');
    expect(keypadPress('1200.5', '.')).toBe('1200.5');
    expect(keypadPress('12', 'back')).toBe('1');
    expect(keypadPress('12', 'clear')).toBe('');
    expect(keypadValue('')).toBe(0);
    expect(keypadPress('9999999', '9')).toBe('9999999');
  });

  it('adds up the denomination count', () => {
    expect(DENOMINATIONS[0]).toBe(100_000);
    expect(countTotal({ 100000: 2, 25: 4, 500: 0 })).toBe(200_100);
  });

  it('lists only active discounts a line can take', () => {
    const line = { kind: 'item', discountEligible: true };
    expect(usableDiscounts(snapshot.discount_types, line, 'vat_inclusive').map((d) => d.code)).toEqual(['SENIOR']);
    expect(usableDiscounts(snapshot.discount_types, line, 'none')).toEqual([]);
    expect(
      usableDiscounts(snapshot.discount_types, { kind: 'bundle', discountEligible: false }, 'vat_inclusive'),
    ).toEqual([]);
  });

  it('moves the cart onto a new version: new prices, gone items dropped, payments cleared', () => {
    const cart = Object.freeze({
      profileId: 'P',
      profileVersion: 1,
      taxMode: 'vat_inclusive',
      vatPpm: 120_000,
      payments: [{ method: 'CASH', amount_centavos: 50_000 }],
      lines: [
        {
          key: 'a',
          productId: burger.product_id,
          pageId: page.id,
          sku: 'BRG-1',
          name: 'Burger',
          kind: 'item',
          priceCentavos: 9_000,
          qty: 2,
          modifiers: [{ optionId: '01KB0MO0000000000000000001', name: 'Cheese', deltaCentavos: 1_000 }],
          discountEligible: true,
          bundleDiscountPpm: null,
          discount: { code: 'SENIOR', kind: 'statutory_senior_pwd', rate_ppm: 200_000, requires_reference: true },
          reference: 'X1',
        },
        {
          key: 'b',
          productId: fries.product_id,
          pageId: page.id,
          sku: 'FRY',
          name: 'Fries',
          kind: 'item',
          priceCentavos: 5_000,
          qty: 1,
          modifiers: [],
          discountEligible: true,
          bundleDiscountPpm: null,
          discount: null,
          reference: null,
        },
      ],
    });
    const { cart: next, dropped } = repriceCart(
      /** @type {any} */ (cart),
      { ...snapshot, profile: { ...snapshot.profile, tax_mode: 'vat_inclusive', vat_ppm: 120_000 } },
      2,
    );
    expect(dropped).toEqual(['Fries']);
    expect(next.profileVersion).toBe(2);
    expect(next.payments).toEqual([]);
    expect(next.lines).toHaveLength(1);
    expect(next.lines[0]).toMatchObject({ key: 'a', qty: 2, priceCentavos: 11_200, reference: 'X1' });
    expect(next.lines[0].modifiers[0].deltaCentavos).toBe(1_500);
  });
});
