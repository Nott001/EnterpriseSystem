// @ts-check
/**
 * Pure helpers for the POS register (spec 09 §8): tiles from the published snapshot, search and barcode lookup,
 * modifier rules, quick-cash amounts, the cash keypad and the denomination count. No DOM, no requests.
 */
import { parseMoney } from '../../core/money.js';

/** @typedef {import('../../components/pos/pos-tile.js').PosTileModel} PosTileModel */
/** @typedef {import('./cart-store.js').TileItem} TileItem */

/** Notes and coins counted at shift close, in centavos (same list as PHP `Denominations::ALL`). */
export const DENOMINATIONS = Object.freeze([100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 100, 25]);
const MAX_RESULTS = 20;
const MAX_KEYPAD_DIGITS = 7; // ₱9,999,999 is more than any tender.

/** @param {string} productId */
function imageUrl(productId) {
  return `/api/v1/catalog/products/${encodeURIComponent(productId)}/image?size=160`;
}

/**
 * @param {any} item A snapshot page item.
 * @param {any[]} schema The profile's attribute_schema.
 * @returns {PosTileModel}
 */
function tile(item, schema) {
  const captions = (schema ?? [])
    .filter((f) => f.show_on_tile)
    .map((f) => {
      const value = item.attributes?.[f.key];
      if (value === null || value === undefined || value === '') return '';
      return f.type === 'boolean' ? (value ? f.label : '') : String(value);
    })
    .filter(Boolean);
  return {
    id: item.product_id,
    name: item.name ?? '',
    priceCentavos: item.price_centavos ?? 0,
    color: item.tile_color ?? null,
    imageUrl: item.has_image ? imageUrl(item.product_id) : null,
    captions,
    badge: item.type === 'bundle' ? 'Bundle' : null,
    disabled: item.active === false,
    note: item.active === false ? 'not for sale' : null,
  };
}

/**
 * @param {any} page A snapshot page.
 * @param {any[]} schema
 * @returns {PosTileModel[]}
 */
export function tilesForPage(page, schema) {
  return (page?.items ?? []).map((/** @type {any} */ item) => tile(item, schema));
}

/**
 * @param {any} item A snapshot page item.
 * @param {string | null} pageId
 * @returns {TileItem}
 */
export function tileItem(item, pageId) {
  return {
    productId: item.product_id,
    pageId,
    sku: item.sku,
    name: item.name,
    kind: item.type === 'bundle' ? 'bundle' : 'item',
    priceCentavos: item.price_centavos,
    discountEligible: Boolean(item.discount_eligible),
    bundleDiscountPpm: item.bundle_discount_ppm ?? null,
  };
}

/**
 * Search or a scan: an exact barcode or SKU wins; otherwise names containing the text (2+ characters).
 * Each product appears once (its first page). Inactive items are never offered.
 * @param {any} snapshot
 * @param {string} query
 * @returns {{ item: any, pageId: string }[]}
 */
export function findItems(snapshot, query) {
  const text = query.trim().toLowerCase();
  if (text === '') return [];
  /** @type {Map<string, { item: any, pageId: string }>} */
  const all = new Map();
  for (const page of snapshot?.pages ?? []) {
    for (const item of page.items ?? []) {
      if (item.active === false || all.has(item.product_id)) continue;
      all.set(item.product_id, { item, pageId: page.id });
    }
  }
  const entries = [...all.values()];
  const exact = entries.filter(
    ({ item }) => String(item.barcode ?? '').toLowerCase() === text || String(item.sku ?? '').toLowerCase() === text,
  );
  if (exact.length > 0) return exact.slice(0, MAX_RESULTS);
  if (text.length < 2) return [];
  return entries
    .filter(({ item }) =>
      String(item.name ?? '')
        .toLowerCase()
        .includes(text),
    )
    .slice(0, MAX_RESULTS);
}

/**
 * The first modifier group whose choice breaks its min/max, as a message; null when all are fine.
 * @param {any[]} groups
 * @param {string[]} chosen Option ids.
 */
export function modifierProblem(groups, chosen) {
  for (const group of groups ?? []) {
    const picked = (group.options ?? []).filter((/** @type {any} */ o) => chosen.includes(o.id)).length;
    const min = Number(group.min_select) || 0;
    const max = Number(group.max_select) || 0;
    if (picked < min)
      return min === max ? `Choose ${min} for ${group.name}.` : `Choose at least ${min} for ${group.name}.`;
    if (max > 0 && picked > max) return `Choose at most ${max} for ${group.name}.`;
  }
  return null;
}

/**
 * Exact amount plus the next ₱100 / ₱500 / ₱1,000 bills (design system §11), without repeats.
 * @param {number} due
 * @returns {number[]}
 */
export function quickCash(due) {
  if (!(due > 0)) return [];
  // The next bill strictly above the amount, so an exact multiple still gets a larger offer.
  const above = (/** @type {number} */ step) => (Math.floor(due / step) + 1) * step;
  return [...new Set([due, above(10_000), above(50_000), above(100_000)])];
}

/**
 * The keypad text after a key: '0'–'9', '00', '.', 'back' or 'clear'. At most 2 decimals and 7 whole digits.
 * @param {string} text
 * @param {string} key
 */
export function keypadPress(text, key) {
  if (key === 'clear') return '';
  if (key === 'back') return text.slice(0, -1);
  if (key === '.') return text.includes('.') ? text : `${text === '' ? '0' : text}.`;
  if (!/^\d{1,2}$/.test(key)) return text;
  const next = text + key;
  const [whole, decimals = ''] = next.split('.');
  if (decimals.length > 2 || whole.replace(/^0+(?=\d)/, '').length > MAX_KEYPAD_DIGITS) return text;
  return next;
}

/** @param {string} text Keypad text; empty is zero. */
export function keypadValue(text) {
  if (text === '' || text === '.') return 0;
  try {
    return parseMoney(text);
  } catch {
    return 0;
  }
}

/**
 * @param {Record<string | number, number>} counts denomination centavos → count
 */
export function countTotal(counts) {
  return Object.entries(counts).reduce((sum, [d, n]) => sum + Number(d) * (Number(n) || 0), 0);
}

/**
 * Active discount types the line can take (spec 09 §3: statutory needs VAT-inclusive pricing; bundles and
 * ineligible items take none).
 * @param {any[]} types The snapshot's discount_types.
 * @param {{ kind: string, discountEligible: boolean }} line
 * @param {string} taxMode
 */
export function usableDiscounts(types, line, taxMode) {
  if (line.kind === 'bundle' || !line.discountEligible) return [];
  return (types ?? []).filter(
    (d) =>
      d.active !== false && d.kind !== 'none' && (d.kind !== 'statutory_senior_pwd' || taxMode === 'vat_inclusive'),
  );
}

/**
 * The cart moved onto a newly published version (after `PRICE_CHANGED` or `ITEM_NOT_IN_VERSION`): prices, names and
 * modifier deltas come from the new snapshot; lines whose product, page or modifier is gone, or that is no longer
 * for sale, are dropped; a discount the line can no longer take is cleared.
 * @param {import('./cart-store.js').Cart} cart
 * @param {any} snapshot
 * @param {number} version
 * @returns {{ cart: import('./cart-store.js').Cart, dropped: string[] }}
 */
export function repriceCart(cart, snapshot, version) {
  /** @type {string[]} */
  const dropped = [];
  const lines = [];
  for (const line of cart.lines) {
    const page = (snapshot?.pages ?? []).find((/** @type {any} */ p) => p.id === line.pageId);
    const item = page?.items?.find((/** @type {any} */ i) => i.product_id === line.productId);
    const options = new Map(
      (item?.modifier_groups ?? []).flatMap((/** @type {any} */ g) =>
        (g.options ?? []).map((/** @type {any} */ o) => [o.id, o]),
      ),
    );
    if (!item || item.active === false || line.modifiers.some((m) => !options.has(m.optionId))) {
      dropped.push(line.name);
      continue;
    }
    const base = tileItem(item, line.pageId);
    const next = {
      ...line,
      name: base.name,
      sku: base.sku,
      kind: base.kind,
      priceCentavos: base.priceCentavos,
      discountEligible: base.discountEligible,
      bundleDiscountPpm: base.bundleDiscountPpm,
      modifiers: line.modifiers.map((m) => ({
        ...m,
        name: options.get(m.optionId).name,
        deltaCentavos: options.get(m.optionId).price_delta_centavos,
      })),
    };
    const stillAllowed =
      next.discount === null ||
      usableDiscounts(snapshot?.discount_types, next, snapshot?.profile?.tax_mode ?? cart.taxMode).some(
        (/** @type {any} */ d) => d.code === next.discount?.code,
      );
    lines.push(Object.freeze(stillAllowed ? next : { ...next, discount: null, reference: null }));
  }
  const profile = snapshot?.profile ?? {};
  return {
    cart: Object.freeze({
      ...cart,
      profileVersion: version,
      taxMode: profile.tax_mode ?? cart.taxMode,
      vatPpm: profile.vat_ppm ?? cart.vatPpm,
      lines: Object.freeze(lines),
      payments: Object.freeze([]),
    }),
    dropped,
  };
}
