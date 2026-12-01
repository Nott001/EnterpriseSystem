// @ts-check
/**
 * The POS cart (spec 09 §2 steps 4–8). Every operation returns a new state, so a rejected change leaves the cart
 * as it was. Totals always come from `calculateSale`, the calculator the server runs too.
 *
 * - Tapping a tile adds qty 1, or 1 more on the line with the same product, subpage and modifiers and no discount.
 * - Quantities stay within 1–9,999 (`QTY_OUT_OF_RANGE` otherwise); a cart holds at most 200 lines.
 * - The copy kept in `sessionStorage` never holds discount references (spec 09 §2, network loss).
 */
import { calculateSale, MAX_LINES, MAX_QTY, SaleRuleError } from './calc/sale-calculator.js';

/**
 * @typedef {import('./calc/sale-calculator.js').LineDiscount} LineDiscount
 * @typedef {import('./calc/sale-calculator.js').SaleTotals} SaleTotals
 * @typedef {{ optionId: string, name: string, deltaCentavos: number }} CartModifier
 * @typedef {{
 *   key: string, productId: string, pageId: string | null, sku: string, name: string, kind: 'item' | 'bundle',
 *   priceCentavos: number, modifiers: CartModifier[], qty: number, discountEligible: boolean,
 *   bundleDiscountPpm: number | null, discount: LineDiscount | null, reference: string | null
 * }} CartLine
 * @typedef {{
 *   method: 'CASH' | 'CARD_EXTERNAL' | 'EWALLET_EXTERNAL', amount_centavos: number, provider?: string | null,
 *   reference_no?: string | null, card_brand?: string | null, card_last4?: string | null
 * }} Payment
 * @typedef {{ profileId: string, profileVersion: number, taxMode: 'none' | 'vat_inclusive', vatPpm: number, lines: readonly CartLine[], payments: readonly Payment[] }} Cart
 * @typedef {{
 *   productId: string, pageId?: string | null, sku: string, name: string, kind: 'item' | 'bundle', priceCentavos: number,
 *   discountEligible: boolean, bundleDiscountPpm: number | null
 * }} TileItem
 */

/**
 * @param {{ profileId: string, profileVersion: number, taxMode: 'none' | 'vat_inclusive', vatPpm: number }} profile
 * @returns {Cart}
 */
export function emptyCart({ profileId, profileVersion, taxMode, vatPpm }) {
  return Object.freeze({ profileId, profileVersion, taxMode, vatPpm, lines: [], payments: [] });
}

/**
 * @param {string} productId
 * @param {string | null} pageId
 * @param {CartModifier[]} modifiers
 */
function identity(productId, pageId, modifiers) {
  return [productId, pageId ?? '', ...modifiers.map((m) => m.optionId).sort()].join('|');
}

const MAX_PAYMENTS = 5;
let counter = 0;
const nextKey = () => `l${(counter += 1)}`;

/**
 * @param {Cart} cart
 * @param {Partial<Cart>} change
 * @returns {Cart}
 */
const with_ = (cart, change) => Object.freeze({ ...cart, ...change });

/** @param {number} qty */
function checkQty(qty) {
  if (!Number.isInteger(qty) || qty < 1 || qty > MAX_QTY) {
    throw new SaleRuleError('QTY_OUT_OF_RANGE', `Enter a quantity from 1 to ${MAX_QTY}.`);
  }
}

/**
 * Adds one of an item (a tile tap or a scan).
 * @param {Cart} cart
 * @param {TileItem} item
 * @param {CartModifier[]} [modifiers]
 * @returns {Cart}
 */
export function addItem(cart, item, modifiers = []) {
  const pageId = item.pageId ?? null;
  if (item.kind === 'bundle') modifiers = []; // A bundle's price is fixed; it takes no modifiers.
  const id = identity(item.productId, pageId, modifiers);
  const same = cart.lines.find((l) => l.discount === null && identity(l.productId, l.pageId, l.modifiers) === id);
  if (same) return setQty(cart, same.key, same.qty + 1);
  if (cart.lines.length >= MAX_LINES) {
    throw new SaleRuleError('CART_TOO_LARGE', `A sale can have at most ${MAX_LINES} lines.`);
  }
  /** @type {CartLine} */
  const line = Object.freeze({
    key: nextKey(),
    productId: item.productId,
    pageId,
    sku: item.sku,
    name: item.name,
    kind: item.kind,
    priceCentavos: item.priceCentavos,
    modifiers: modifiers.map((m) => Object.freeze({ ...m })),
    qty: 1,
    discountEligible: item.discountEligible,
    bundleDiscountPpm: item.bundleDiscountPpm,
    discount: null,
    reference: null,
  });
  return with_(cart, { lines: Object.freeze([...cart.lines, line]) });
}

/**
 * @param {Cart} cart
 * @param {string} key
 * @param {(line: CartLine) => CartLine} change
 */
function mapLine(cart, key, change) {
  if (!cart.lines.some((l) => l.key === key)) return cart;
  return with_(cart, { lines: Object.freeze(cart.lines.map((l) => (l.key === key ? Object.freeze(change(l)) : l))) });
}

/**
 * @param {Cart} cart
 * @param {string} key
 * @param {number} qty
 * @returns {Cart}
 */
export function setQty(cart, key, qty) {
  checkQty(qty);
  return mapLine(cart, key, (l) => ({ ...l, qty }));
}

/**
 * @param {Cart} cart
 * @param {string} key
 * @param {1 | -1} step
 * @returns {Cart}
 */
export function stepQty(cart, key, step) {
  const line = cart.lines.find((l) => l.key === key);
  return line ? setQty(cart, key, line.qty + step) : cart;
}

/**
 * @param {Cart} cart
 * @param {string} key
 * @returns {Cart}
 */
export function removeLine(cart, key) {
  return with_(cart, { lines: Object.freeze(cart.lines.filter((l) => l.key !== key)) });
}

/**
 * @param {LineDiscount | null} discount
 * @param {CartLine} line
 */
function canTake(discount, line) {
  return discount === null || discount.kind === 'none' || (line.kind === 'item' && line.discountEligible);
}

/**
 * Sets or clears a line's discount. A type that needs a reference takes it here; other types drop it. A cleared
 * line joins an identical undiscounted line (`QTY_OUT_OF_RANGE` if together they pass 9,999).
 * @param {Cart} cart
 * @param {string} key
 * @param {LineDiscount | null} discount
 * @param {string | null} [reference]
 * @returns {Cart}
 */
export function setDiscount(cart, key, discount, reference = null) {
  const line = cart.lines.find((l) => l.key === key);
  if (!line) return cart;
  if (!canTake(discount, line)) throw new SaleRuleError('DISCOUNT_NOT_ELIGIBLE', "This item can't take that discount.");
  const ref = discount?.requires_reference ? (reference ?? '').trim() || null : null;
  if (discount === null) {
    // Without its discount the line may match a plain one: they become one line, as a tile tap would.
    const id = identity(line.productId, line.pageId, line.modifiers);
    const twin = cart.lines.find(
      (l) => l.key !== key && l.discount === null && identity(l.productId, l.pageId, l.modifiers) === id,
    );
    if (twin) return removeLine(setQty(cart, twin.key, twin.qty + line.qty), key);
  }
  return mapLine(cart, key, (l) => ({ ...l, discount, reference: ref }));
}

/**
 * "Apply discount to all eligible lines" (spec 09 §2 step 5). Ineligible lines are left as they are.
 * @param {Cart} cart
 * @param {LineDiscount | null} discount
 * @param {string | null} [reference]
 * @returns {Cart}
 */
export function applyDiscountToAll(cart, discount, reference = null) {
  return cart.lines.reduce(
    (acc, l) => (canTake(discount, l) ? setDiscount(acc, l.key, discount, reference) : acc),
    cart,
  );
}

/**
 * @param {Cart} cart
 * @param {readonly Payment[]} payments
 * @returns {Cart}
 */
export function setPayments(cart, payments) {
  return with_(cart, { payments: Object.freeze(payments.map((p) => Object.freeze({ ...p }))) });
}

/**
 * Adds a tender (split payment: at most 5, as the server allows).
 * @param {Cart} cart
 * @param {Payment} payment
 * @returns {Cart}
 */
export function addPayment(cart, payment) {
  if (cart.payments.length >= MAX_PAYMENTS) {
    throw new SaleRuleError('PAYMENT_INVALID', `A sale can have at most ${MAX_PAYMENTS} payments.`);
  }
  return setPayments(cart, [...cart.payments, payment]);
}

/**
 * @param {Cart} cart
 * @param {number} index
 * @returns {Cart}
 */
export function removePayment(cart, index) {
  return setPayments(
    cart,
    cart.payments.filter((_, i) => i !== index),
  );
}

/**
 * @param {Cart} cart
 * @returns {Cart}
 */
export function clearCart(cart) {
  return with_(cart, { lines: Object.freeze([]), payments: Object.freeze([]) });
}

/** Spec 09 §8 names the action `reset`. */
export const reset = clearCart;

/**
 * The cart in the calculator's shape.
 * @param {Cart} cart
 * @param {boolean} [withPayments]
 * @returns {import('./calc/sale-calculator.js').CartInput}
 */
export function toCalculatorInput(cart, withPayments = false) {
  return {
    tax_mode: cart.taxMode,
    vat_ppm: cart.vatPpm,
    lines: cart.lines.map((l) => ({
      kind: l.kind,
      price_centavos: l.priceCentavos,
      modifier_deltas_centavos: l.modifiers.map((m) => m.deltaCentavos),
      qty: l.qty,
      discount_eligible: l.discountEligible,
      bundle_discount_ppm: l.bundleDiscountPpm,
      discount: l.discount,
      reference: l.reference,
    })),
    payments: withPayments
      ? cart.payments.map((p) => ({ method: p.method, amount_centavos: p.amount_centavos }))
      : null,
  };
}

/**
 * Totals, or the first broken rule. An empty cart has no totals and no error.
 * @param {Cart} cart
 * @param {boolean} [withPayments]
 * @returns {{ totals: SaleTotals | null, error: SaleRuleError | null }}
 */
export function cartTotals(cart, withPayments = false) {
  if (cart.lines.length === 0) return { totals: null, error: null };
  try {
    return { totals: calculateSale(toCalculatorInput(cart, withPayments)), error: null };
  } catch (e) {
    if (e instanceof SaleRuleError) return { totals: null, error: e };
    throw e;
  }
}

/**
 * The POST /pos/sales (or /pos/quotes) body.
 * @param {Cart} cart
 * @param {number | null} expectedAmountDue Null for a quote.
 */
export function toRequest(cart, expectedAmountDue) {
  /** @type {Record<string, unknown>} */
  const body = {
    profile_id: cart.profileId,
    profile_version: cart.profileVersion,
    lines: cart.lines.map((l) => ({
      product_id: l.productId,
      page_id: l.pageId,
      modifier_option_ids: l.modifiers.map((m) => m.optionId),
      qty: l.qty,
      discount_code: l.discount?.code ?? null,
      reference: l.reference,
    })),
  };
  if (expectedAmountDue !== null) {
    body.payments = cart.payments.map((p) => ({ ...p }));
    body.expected_amount_due_centavos = expectedAmountDue;
  }
  return body;
}

/**
 * The copy kept in sessionStorage: no references, no payment references (spec 09 §2).
 * @param {Cart} cart
 * @returns {string}
 */
export function serializeCart(cart) {
  return JSON.stringify({
    ...cart,
    lines: cart.lines.map((l) => ({ ...l, reference: null })),
    payments: cart.payments.map((p) => ({ method: p.method, amount_centavos: p.amount_centavos })),
  });
}

/**
 * Restores a cart saved by `serializeCart` for the same profile version, else null.
 * @param {string | null} text
 * @param {{ profileId: string, profileVersion: number }} profile
 * @returns {Cart | null}
 */
export function restoreCart(text, profile) {
  if (!text) return null;
  try {
    const data = JSON.parse(text);
    if (
      data?.profileId !== profile.profileId ||
      data?.profileVersion !== profile.profileVersion ||
      !Array.isArray(data.lines)
    ) {
      return null;
    }
    const lines = data.lines.map((/** @type {CartLine} */ l) =>
      Object.freeze({ ...l, key: nextKey(), reference: null }),
    );
    return Object.freeze({ ...data, lines: Object.freeze(lines), payments: Object.freeze([]) });
  } catch {
    return null;
  }
}
