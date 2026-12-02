// @ts-check
/**
 * The sale calculation of spec 09 §3, identical to PHP `Modules\Sales\Domain\Pricing\SaleCalculator`.
 * Integer centavos and ppm only; R(n, d) is `divRoundHalfUp`. Totals are always recomputed from the lines.
 * Every rule is checked by the shared fixtures in /shared/fixtures/pos/ (run by both languages).
 */
import { divRoundHalfUp } from '../../../core/money.js';

export const MAX_QTY = 9999;
export const MAX_LINE_GROSS = 1_000_000_000;
export const MAX_LINES = 200;
const PPM = 1_000_000;
const METHODS = ['CASH', 'CARD_EXTERNAL', 'EWALLET_EXTERNAL'];

/**
 * @typedef {{ code: string, kind: 'none' | 'percent_line' | 'statutory_senior_pwd', rate_ppm: number, requires_reference: boolean }} LineDiscount
 * @typedef {{
 *   kind: 'item' | 'bundle', price_centavos: number, modifier_deltas_centavos: number[], qty: number,
 *   discount_eligible: boolean, bundle_discount_ppm: number | null, discount: LineDiscount | null, reference?: string | null
 * }} CartLine
 * @typedef {{ method: string, amount_centavos: number }} Tender
 * @typedef {{ tax_mode: 'none' | 'vat_inclusive', vat_ppm: number, lines: CartLine[], payments?: Tender[] | null }} CartInput
 * @typedef {{
 *   unit_price_centavos: number, line_gross_centavos: number, discount_centavos: number, line_net_centavos: number,
 *   vat_exempt: boolean, vat_exemption_centavos: number
 * }} PricedLine
 * @typedef {{ paid_cash_centavos: number, paid_noncash_centavos: number, paid_total_centavos: number, change_centavos: number }} PaymentSummary
 * @typedef {{
 *   lines: PricedLine[], total_qty: number, gross_total_centavos: number, discount_total_centavos: number,
 *   amount_due_centavos: number, vatable_sales_centavos: number, vat_amount_centavos: number,
 *   vat_exempt_sales_centavos: number, payment: PaymentSummary | null
 * }} SaleTotals
 */

/** A broken sale rule, with the same stable code the server returns. */
export class SaleRuleError extends Error {
  /**
   * @param {string} code
   * @param {string} message
   * @param {{ line?: number, payment?: number }} [context]
   */
  constructor(code, message, context = {}) {
    super(message);
    this.name = 'SaleRuleError';
    this.code = code;
    this.context = context;
  }
}

/**
 * (a × b) / den rounded half away from zero, exact through BigInt.
 * @param {number} a
 * @param {number} b
 * @param {number} den
 */
function mulDiv(a, b, den) {
  const result = divRoundHalfUp(BigInt(a) * BigInt(b), BigInt(den));
  return safe(result);
}

/** @param {bigint | number} value */
function safe(value) {
  const n = Number(value);
  if (!Number.isSafeInteger(n)) throw new RangeError('Arithmetic overflow');
  return n + 0;
}

/**
 * @param {CartInput} cart
 * @returns {SaleTotals}
 */
export function calculateSale(cart) {
  if (cart.lines.length === 0) throw new SaleRuleError('CART_EMPTY', 'Add at least one item.');
  if (cart.lines.length > MAX_LINES) {
    throw new SaleRuleError('CART_TOO_LARGE', `A sale can have at most ${MAX_LINES} lines.`);
  }

  /** @type {PricedLine[]} */
  const lines = [];
  let qty = 0;
  let gross = 0;
  let discount = 0;
  let due = 0;
  let vatableNet = 0;
  let exempt = 0;
  cart.lines.forEach((line, i) => {
    const priced = priceLine(cart, line, i);
    lines.push(priced);
    qty += line.qty;
    gross = safe(gross + priced.line_gross_centavos);
    discount = safe(discount + priced.discount_centavos);
    due = safe(due + priced.line_net_centavos);
    if (priced.vat_exempt) exempt += priced.line_net_centavos;
    else vatableNet += priced.line_net_centavos;
  });

  let vatableSales = 0;
  let vatAmount = 0;
  let exemptSales = 0;
  if (cart.tax_mode === 'vat_inclusive') {
    vatableSales = mulDiv(vatableNet, PPM, PPM + cart.vat_ppm);
    vatAmount = vatableNet - vatableSales;
    exemptSales = exempt;
  }

  return {
    lines,
    total_qty: qty,
    gross_total_centavos: gross,
    discount_total_centavos: discount,
    amount_due_centavos: due,
    vatable_sales_centavos: vatableSales,
    vat_amount_centavos: vatAmount,
    vat_exempt_sales_centavos: exemptSales,
    payment: cart.payments === undefined || cart.payments === null ? null : pay(cart.payments, due),
  };
}

/**
 * §3.6: a partial refund of a line is R(line_net × refund_qty, qty); the last remaining units take whatever is
 * left, so a line's refunds always sum to its net exactly.
 * @param {{ line_net_centavos: number, qty: number, refunded_qty: number, refunded_amount_centavos: number, refund_qty: number }} input
 */
export function refundAmount({ line_net_centavos, qty, refunded_qty, refunded_amount_centavos, refund_qty }) {
  if (!Number.isInteger(refund_qty) || refund_qty < 1 || refund_qty > MAX_QTY) {
    throw new SaleRuleError('QTY_OUT_OF_RANGE', `Refund a quantity from 1 to ${MAX_QTY}.`);
  }
  if (refunded_qty + refund_qty > qty) {
    throw new SaleRuleError(
      'REFUND_EXCEEDS_REMAINING',
      `Only ${qty - refunded_qty} of this line can still be refunded.`,
    );
  }
  if (refunded_qty + refund_qty === qty) return line_net_centavos - refunded_amount_centavos;
  return mulDiv(line_net_centavos, refund_qty, qty);
}

/**
 * @param {CartInput} cart
 * @param {CartLine} line
 * @param {number} i
 * @returns {PricedLine}
 */
function priceLine(cart, line, i) {
  const context = { line: i };
  if (!Number.isInteger(line.qty) || line.qty < 1 || line.qty > MAX_QTY) {
    throw new SaleRuleError('QTY_OUT_OF_RANGE', `Enter a quantity from 1 to ${MAX_QTY}.`, context);
  }
  const unit =
    line.kind === 'bundle'
      ? line.price_centavos
      : safe(line.modifier_deltas_centavos.reduce((sum, d) => sum + d, line.price_centavos));
  const lineGross = mulDiv(unit, line.qty, 1);
  if (lineGross > MAX_LINE_GROSS) {
    throw new SaleRuleError('LINE_AMOUNT_OUT_OF_RANGE', 'A line can be at most ₱10,000,000.00.', context);
  }

  const chosen = line.discount;
  const kind = chosen === null ? 'none' : chosen.kind;
  if (chosen !== null && chosen.requires_reference && String(line.reference ?? '').trim() === '') {
    throw new SaleRuleError(
      'DISCOUNT_REFERENCE_REQUIRED',
      `Enter the ID or reference number for ${chosen.code}.`,
      context,
    );
  }
  if (kind === 'statutory_senior_pwd' && cart.tax_mode !== 'vat_inclusive') {
    throw new SaleRuleError('DISCOUNT_NOT_ALLOWED', 'The statutory discount needs VAT-inclusive pricing.', context);
  }
  if (
    (kind === 'percent_line' || kind === 'statutory_senior_pwd') &&
    (line.kind === 'bundle' || !line.discount_eligible)
  ) {
    throw new SaleRuleError('DISCOUNT_NOT_ELIGIBLE', "This item can't take that discount.", context);
  }

  /** @param {number} off @param {boolean} vatExempt @param {number} vatExemption */
  const priced = (off, vatExempt = false, vatExemption = 0) => ({
    unit_price_centavos: unit,
    line_gross_centavos: lineGross,
    discount_centavos: off,
    line_net_centavos: lineGross - off,
    vat_exempt: vatExempt,
    vat_exemption_centavos: vatExemption,
  });

  if (line.kind === 'bundle') {
    return priced(mulDiv(mulDiv(unit, line.bundle_discount_ppm ?? 0, PPM), line.qty, 1));
  }
  if (kind === 'percent_line' && chosen) return priced(mulDiv(lineGross, chosen.rate_ppm, PPM));
  if (kind === 'statutory_senior_pwd' && chosen) {
    const vatExclusive = mulDiv(lineGross, PPM, PPM + cart.vat_ppm);
    const statutory = mulDiv(vatExclusive, chosen.rate_ppm, PPM);
    const net = vatExclusive - statutory;
    return priced(lineGross - net, true, lineGross - vatExclusive);
  }
  return priced(0);
}

/**
 * @param {Tender[]} payments
 * @param {number} due
 * @returns {PaymentSummary}
 */
function pay(payments, due) {
  let cash = 0;
  let noncash = 0;
  payments.forEach((tender, i) => {
    if (!METHODS.includes(tender.method) || !Number.isInteger(tender.amount_centavos) || tender.amount_centavos < 1) {
      throw new SaleRuleError('PAYMENT_INVALID', 'Each payment needs a method and an amount above zero.', {
        payment: i,
      });
    }
    if (tender.method === 'CASH') cash = safe(cash + tender.amount_centavos);
    else noncash = safe(noncash + tender.amount_centavos);
  });
  if (noncash > due) {
    throw new SaleRuleError('NONCASH_EXCEEDS_DUE', "Card and e-wallet payments can't be more than the amount due.");
  }
  if (cash + noncash < due) throw new SaleRuleError('PAYMENT_INSUFFICIENT', 'The payment is less than the amount due.');
  return {
    paid_cash_centavos: cash,
    paid_noncash_centavos: noncash,
    paid_total_centavos: cash + noncash,
    change_centavos: cash + noncash - due,
  };
}
