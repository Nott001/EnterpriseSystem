// @ts-check
/**
 * ULID generator (00 §4): 48-bit millisecond time + 80 bits of randomness, Crockford base32.
 * Monotonic: within one millisecond (or if the clock steps back) the random part of the
 * previous ID is incremented, so IDs from this module always sort in creation order.
 */

const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
const TIME_LENGTH = 10;
const RANDOM_LENGTH = 16;
const MAX_TIME = 2 ** 48 - 1;

let lastTime = -1;
/** @type {number[]} */
let lastRandom = [];

/** @returns {number[]} sixteen 5-bit values */
function randomDigits() {
  const bytes = new Uint8Array(RANDOM_LENGTH);
  globalThis.crypto.getRandomValues(bytes);
  return Array.from(bytes, (b) => b & 31);
}

/**
 * Adds one to a base32 digit array.
 * @param {number[]} digits
 * @returns {number[]}
 */
function increment(digits) {
  const next = digits.slice();
  for (let i = next.length - 1; i >= 0; i--) {
    if (next[i] < 31) {
      next[i] += 1;
      return next;
    }
    next[i] = 0;
  }
  throw new RangeError('ULID random component overflow');
}

/** @param {number} time */
function encodeTime(time) {
  let out = '';
  let rest = time;
  for (let i = 0; i < TIME_LENGTH; i++) {
    out = ALPHABET[rest % 32] + out;
    rest = Math.floor(rest / 32);
  }
  return out;
}

/**
 * Returns a new ULID, e.g. `01HF7YAT00XXXXXXXXXXXXXXXX`.
 * @returns {string}
 */
export function ulid() {
  const now = Date.now();
  if (!Number.isSafeInteger(now) || now < 0 || now > MAX_TIME) throw new RangeError('Clock out of ULID range');
  if (now <= lastTime) {
    lastRandom = increment(lastRandom);
  } else {
    lastTime = now;
    lastRandom = randomDigits();
  }
  return encodeTime(lastTime) + lastRandom.map((d) => ALPHABET[d]).join('');
}
