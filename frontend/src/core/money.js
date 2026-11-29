// @ts-check
/**
 * Money math and money text (00 §4, 01 §7). Mirrors the PHP Shared kernel.
 *
 * - Amounts are integer centavos. No floating-point arithmetic touches money: Numbers must be
 *   safe integers, products are checked with BigInt, and text is parsed digit by digit.
 * - Every division rounds half away from zero (`divRoundHalfUp`).
 */

const MAX_SAFE = BigInt(Number.MAX_SAFE_INTEGER);
const PPM_DENOMINATOR = 1_000_000;

/** @param {...number} values */
function assertSafeIntegers(...values) {
  for (const value of values) {
    if (!Number.isSafeInteger(value)) throw new RangeError('Unsafe integer');
  }
}

/**
 * Converts an exact BigInt result back to a Number, or throws if it is outside the safe range.
 * @param {bigint} value
 */
function toSafeNumber(value) {
  if (value > MAX_SAFE || value < -MAX_SAFE) throw new RangeError('Arithmetic overflow');
  return Number(value);
}

/**
 * Integer division rounding half away from zero: 5/2 → 3, −5/2 → −3.
 * Numbers must be safe integers; BigInt operands return a BigInt. Mixing the two is a TypeError.
 * @template {number | bigint} T
 * @param {T} num
 * @param {T} den
 * @returns {T}
 */
export function divRoundHalfUp(num, den) {
  if (typeof num === 'bigint' || typeof den === 'bigint') {
    if (typeof num !== 'bigint' || typeof den !== 'bigint') {
      throw new TypeError('divRoundHalfUp needs two Numbers or two BigInts');
    }
    if (den === 0n) throw new RangeError('Division by zero');
    const quotient = num / den;
    const remainder = num % den;
    const absRemainder = remainder < 0n ? -remainder : remainder;
    const absDen = den < 0n ? -den : den;
    if (absRemainder * 2n >= absDen) {
      return /** @type {T} */ (quotient + (num < 0n === den < 0n ? 1n : -1n));
    }
    return /** @type {T} */ (quotient);
  }

  assertSafeIntegers(num, den);
  if (den === 0) throw new RangeError('Division by zero');
  // For safe integers `%` is exact and `num - remainder` divides evenly, so the quotient is exact.
  const remainder = num % den;
  let quotient = (num - remainder) / den;
  if (Math.abs(remainder) >= Math.abs(den) - Math.abs(remainder)) {
    quotient += num < 0 === den < 0 ? 1 : -1;
  }
  // `+ 0` turns -0 into 0.
  return /** @type {T} */ (quotient + 0);
}

/**
 * Multiplies an amount by an integer quantity.
 * @param {number} centavos
 * @param {number} qty
 * @returns {number}
 */
export function multiplyQty(centavos, qty) {
  assertSafeIntegers(centavos, qty);
  return toSafeNumber(BigInt(centavos) * BigInt(qty)) + 0;
}

/**
 * Applies a rate in ppm (30% = 300000): `divRoundHalfUp(centavos × ppm, 1_000_000)`.
 * Throws `RangeError('Arithmetic overflow')` when the product is beyond `Number.MAX_SAFE_INTEGER`.
 * @param {number} centavos
 * @param {number} ppm
 * @returns {number}
 */
export function applyRate(centavos, ppm) {
  assertSafeIntegers(centavos, ppm);
  return divRoundHalfUp(toSafeNumber(BigInt(centavos) * BigInt(ppm)), PPM_DENOMINATOR);
}

/** @type {Intl.NumberFormat | undefined} */
let currencyFormat;

/**
 * Formats centavos as `₱1,234.50`, negatives as `-₱1,234.50`.
 * The amount reaches Intl as an exact decimal string, never as a float.
 * @param {number | bigint} centavos
 * @returns {string}
 */
export function formatCentavos(centavos) {
  if (typeof centavos === 'number') assertSafeIntegers(centavos);
  const value = BigInt(centavos);
  const negative = value < 0n;
  const digits = (negative ? -value : value).toString().padStart(3, '0');
  const decimal = `${digits.slice(0, -2)}.${digits.slice(-2)}`;
  currencyFormat ??= new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
  // Intl accepts decimal strings (Intl.NumberFormat v3); the cast covers older lib typings.
  const formatted = currencyFormat.format(/** @type {any} */ (decimal)).replace(/[\s\u00a0\u202f]/g, '');
  return negative ? `-${formatted}` : formatted;
}

/** @typedef {'EMPTY' | 'INVALID' | 'TOO_MANY_DECIMALS' | 'NEGATIVE' | 'TOO_LARGE'} MoneyParseReason */

/** @type {Record<MoneyParseReason, string>} */
const PARSE_MESSAGES = {
  EMPTY: 'Enter an amount.',
  INVALID: 'Enter an amount like 1,234.50.',
  TOO_MANY_DECIMALS: 'Use at most 2 decimal places.',
  NEGATIVE: 'Enter an amount of zero or more.',
  TOO_LARGE: 'Enter a smaller amount.',
};

export class MoneyParseError extends Error {
  /**
   * @param {MoneyParseReason} reason
   */
  constructor(reason) {
    super(PARSE_MESSAGES[reason]);
    this.name = 'MoneyParseError';
    /** @type {MoneyParseReason} */
    this.reason = reason;
  }
}

// Optional sign and currency in either order, with optional spaces around them.
const MONEY_PATTERN = /^(-?)\s*(?:(?:₱|PHP)\s*)?(-?)\s*([\d,]*)(?:\.(\d*))?$/i;
const MAX_INPUT_LENGTH = 64;
const GROUPED_INTEGER = /^(?:\d{1,3}(?:,\d{3})+|\d+)?$/;

/**
 * Parses user-typed or pasted money text into integer centavos.
 *
 * Accepts `1,234.50`, `₱ 1,234.5`, ` 12 `, `.5`, `PHP 99.99` and full-width digits (NFKC).
 * Rejects, with a `MoneyParseError` reason: empty text (EMPTY); exponents, wrong grouping,
 * decimal commas, double signs or other characters (INVALID); more than 2 decimals
 * (TOO_MANY_DECIMALS); a minus sign unless `allowNegative` (NEGATIVE); amounts beyond
 * `Number.MAX_SAFE_INTEGER` centavos (TOO_LARGE).
 * @param {string} text
 * @param {{ allowNegative?: boolean }} [options]
 * @returns {number}
 */
export function parseMoney(text, { allowNegative = false } = {}) {
  if (text === null || text === undefined) throw new MoneyParseError('EMPTY');
  if (typeof text !== 'string') throw new MoneyParseError('INVALID');
  const normalized = text.normalize('NFKC').replaceAll('\u2212', '-').trim();
  if (normalized === '') throw new MoneyParseError('EMPTY');
  // No real amount is this long; the cap also bounds regex work on hostile pastes.
  if (normalized.length > MAX_INPUT_LENGTH) throw new MoneyParseError('INVALID');

  const match = MONEY_PATTERN.exec(normalized);
  if (!match) throw new MoneyParseError('INVALID');
  const [, signBefore, signAfter, integerPart, fraction] = match;
  const hasDigits = /\d/.test(integerPart) || /\d/.test(fraction ?? '');
  if ((signBefore && signAfter) || !hasDigits || !GROUPED_INTEGER.test(integerPart)) {
    throw new MoneyParseError('INVALID');
  }
  if (fraction !== undefined && fraction.length > 2) throw new MoneyParseError('TOO_MANY_DECIMALS');

  const digits = integerPart.replaceAll(',', '') + (fraction ?? '').padEnd(2, '0');
  const magnitude = BigInt(digits);
  const negative = Boolean(signBefore || signAfter) && magnitude !== 0n;
  if (negative && !allowNegative) throw new MoneyParseError('NEGATIVE');
  if (magnitude > MAX_SAFE) throw new MoneyParseError('TOO_LARGE');
  return negative ? -Number(magnitude) : Number(magnitude);
}
