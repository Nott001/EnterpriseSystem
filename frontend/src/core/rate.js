// @ts-check
/**
 * Rates are integer parts per million (00 §4): 30% = 300000, 1.375% = 13750.
 * Formatting and parsing work on digits only; no floating-point arithmetic.
 */

const PPM_PER_PERCENT = 10_000;
const MAX_PERCENT_DECIMALS = 4;
const HUNDRED_PERCENT_PPM = 1_000_000n;
const MAX_SAFE = BigInt(Number.MAX_SAFE_INTEGER);
const MAX_INPUT_LENGTH = 32;

/**
 * Formats ppm as a percentage with up to 4 decimals: `300000 → "30%"`, `13750 → "1.375%"`.
 * @param {number} ppm
 * @returns {string}
 */
export function formatPpm(ppm) {
  if (!Number.isSafeInteger(ppm)) throw new RangeError('Unsafe integer');
  const negative = ppm < 0;
  const magnitude = Math.abs(ppm);
  const whole = Math.trunc(magnitude / PPM_PER_PERCENT);
  const fraction = String(magnitude % PPM_PER_PERCENT)
    .padStart(MAX_PERCENT_DECIMALS, '0')
    .replace(/0+$/, '');
  return `${negative ? '-' : ''}${whole}${fraction ? `.${fraction}` : ''}%`;
}

/** @typedef {'EMPTY' | 'INVALID' | 'TOO_MANY_DECIMALS' | 'NEGATIVE' | 'TOO_LARGE'} RateParseReason */

/** @type {Record<RateParseReason, string>} */
const PARSE_MESSAGES = {
  EMPTY: 'Enter a percentage.',
  INVALID: 'Enter a percentage like 12.5.',
  TOO_MANY_DECIMALS: 'Use at most 4 decimal places.',
  NEGATIVE: 'Enter a percentage of zero or more.',
  TOO_LARGE: 'Enter a percentage of 100 or less.',
};

export class RateParseError extends Error {
  /**
   * @param {RateParseReason} reason
   * @param {string} [message]
   */
  constructor(reason, message = PARSE_MESSAGES[reason]) {
    super(message);
    this.name = 'RateParseError';
    /** @type {RateParseReason} */
    this.reason = reason;
  }
}

const PERCENT_PATTERN = /^(-?)(\d*)(?:\.(\d*))?\s*%?$/;

/**
 * Parses a percentage such as `12.5`, `12.5 %` or full-width digits into ppm (max 4 decimals).
 * Values above 100% are rejected (TOO_LARGE) unless `allowAbove100`.
 * @param {string} text
 * @param {{ allowAbove100?: boolean }} [options]
 * @returns {number}
 */
export function parsePercent(text, { allowAbove100 = false } = {}) {
  if (text === null || text === undefined) throw new RateParseError('EMPTY');
  if (typeof text !== 'string') throw new RateParseError('INVALID');
  const normalized = text.normalize('NFKC').replaceAll(String.fromCharCode(0x2212), '-').trim();
  if (normalized === '') throw new RateParseError('EMPTY');
  if (normalized.length > MAX_INPUT_LENGTH) throw new RateParseError('INVALID');

  const match = PERCENT_PATTERN.exec(normalized);
  if (!match) throw new RateParseError('INVALID');
  const [, sign, whole, fraction = ''] = match;
  if (whole === '' && fraction === '') throw new RateParseError('INVALID');
  if (fraction.length > MAX_PERCENT_DECIMALS) throw new RateParseError('TOO_MANY_DECIMALS');

  const ppm = BigInt(whole + fraction.padEnd(MAX_PERCENT_DECIMALS, '0'));
  if (sign && ppm !== 0n) throw new RateParseError('NEGATIVE');
  if (!allowAbove100 && ppm > HUNDRED_PERCENT_PPM) throw new RateParseError('TOO_LARGE');
  if (ppm > MAX_SAFE) throw new RateParseError('TOO_LARGE', 'Enter a smaller percentage.');
  return Number(ppm);
}
