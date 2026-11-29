import { describe, expect, it } from 'vitest';
import { MoneyParseError, applyRate, divRoundHalfUp, formatCentavos, multiplyQty, parseMoney } from './money.js';

/**
 * @param {() => unknown} fn
 * @returns {string | undefined}
 */
function reasonOf(fn) {
  try {
    fn();
  } catch (error) {
    expect(error).toBeInstanceOf(MoneyParseError);
    return /** @type {MoneyParseError} */ (error).reason;
  }
  return undefined;
}

describe('divRoundHalfUp', () => {
  it.each([
    [5, 2, 3],
    [-5, 2, -3],
    [4, 2, 2],
    [7, 3, 2],
    [8, 3, 3],
    [1, 1000000, 0],
    [500000, 1000000, 1],
    [-500000, 1000000, -1],
  ])('spec acceptance pair (%i, %i) -> %i', (num, den, expected) => {
    expect(divRoundHalfUp(num, den)).toBe(expected);
  });

  it('handles negative denominators and never returns -0', () => {
    expect(divRoundHalfUp(5, -2)).toBe(-3);
    expect(divRoundHalfUp(-7, -2)).toBe(4);
    expect(Object.is(divRoundHalfUp(-1, 1000000), 0)).toBe(true);
    expect(Object.is(divRoundHalfUp(0, -5), 0)).toBe(true);
  });

  it('is exact at the edge of the safe integer range', () => {
    expect(divRoundHalfUp(Number.MAX_SAFE_INTEGER, 1)).toBe(Number.MAX_SAFE_INTEGER);
    expect(divRoundHalfUp(Number.MAX_SAFE_INTEGER, 2)).toBe(4503599627370496);
    expect(divRoundHalfUp(-Number.MAX_SAFE_INTEGER, 2)).toBe(-4503599627370496);
  });

  it('throws on division by zero', () => {
    expect(() => divRoundHalfUp(1, 0)).toThrow(new RangeError('Division by zero'));
    expect(() => divRoundHalfUp(1n, 0n)).toThrow(new RangeError('Division by zero'));
  });

  it('Review Focus 4: rejects unsafe integers instead of rounding them', () => {
    expect(() => divRoundHalfUp(Number.MAX_SAFE_INTEGER + 2, 3)).toThrow(new RangeError('Unsafe integer'));
    expect(() => divRoundHalfUp(1.5, 1)).toThrow(new RangeError('Unsafe integer'));
    expect(() => divRoundHalfUp(1, Number.NaN)).toThrow(new RangeError('Unsafe integer'));
  });

  it('supports BigInt operands and returns a BigInt', () => {
    expect(divRoundHalfUp(10n ** 20n + 1n, 2n)).toBe(50000000000000000001n);
    expect(divRoundHalfUp(-5n, 2n)).toBe(-3n);
    expect(divRoundHalfUp(7n, -3n)).toBe(-2n);
  });

  it('refuses to mix Number and BigInt', () => {
    expect(() => divRoundHalfUp(/** @type {any} */ (5n), 2)).toThrow(TypeError);
  });
});

describe('multiplyQty and applyRate', () => {
  it('spec acceptance: 19100 x 3 at 30% is 17190', () => {
    expect(applyRate(multiplyQty(19100, 3), 300000)).toBe(17190);
  });

  it('rounds the rate half away from zero', () => {
    expect(applyRate(100, 125000)).toBe(13);
    expect(applyRate(-100, 125000)).toBe(-13);
  });

  it('Review Focus 4: throws on overflow instead of returning a float-rounded value', () => {
    expect(() => applyRate(9_007_199_254_740, 1_000_000)).toThrow(new RangeError('Arithmetic overflow'));
    expect(() => multiplyQty(Number.MAX_SAFE_INTEGER, 2)).toThrow(new RangeError('Arithmetic overflow'));
    expect(() => multiplyQty(-Number.MAX_SAFE_INTEGER, 2)).toThrow(new RangeError('Arithmetic overflow'));
    expect(() => multiplyQty(1.5, 2)).toThrow(new RangeError('Unsafe integer'));
    expect(() => applyRate(100, 0.5)).toThrow(new RangeError('Unsafe integer'));
  });

  it('allows products right up to the safe limit', () => {
    expect(applyRate(9_007_199_254, 1_000_000)).toBe(9_007_199_254);
    expect(multiplyQty(Number.MAX_SAFE_INTEGER, 1)).toBe(Number.MAX_SAFE_INTEGER);
  });
});

describe('formatCentavos', () => {
  it.each([
    [123450, '₱1,234.50'],
    [-123450, '-₱1,234.50'],
    [0, '₱0.00'],
    [5, '₱0.05'],
    [-5, '-₱0.05'],
    [100000000, '₱1,000,000.00'],
    [Number.MAX_SAFE_INTEGER, '₱90,071,992,547,409.91'],
  ])('%i -> %s', (centavos, expected) => {
    expect(formatCentavos(centavos)).toBe(expected);
  });

  it('formats -0 as zero', () => {
    expect(formatCentavos(-0)).toBe('₱0.00');
  });

  it('rejects non-integers', () => {
    expect(() => formatCentavos(12.5)).toThrow(new RangeError('Unsafe integer'));
  });
});

describe('parseMoney (Review Focus 3: messy pasted input)', () => {
  it.each([
    ['1,234.50', 123450],
    ['₱ 1,234.5', 123450],
    [' 12 ', 1200],
    ['0.05', 5],
    ['１２３', 12300],
    ['1234', 123400],
    ['1,234', 123400],
    ['₱1,000,000.00', 100000000],
    ['PHP 99.99', 9999],
    ['.5', 50],
    ['0', 0],
    ['-0', 0],
  ])('%j -> %i', (text, expected) => {
    expect(parseMoney(text)).toBe(expected);
  });

  it.each([
    ['', 'EMPTY'],
    ['   ', 'EMPTY'],
    ['₱', 'INVALID'],
    ['1.234,50', 'INVALID'],
    ['1e3', 'INVALID'],
    ['--5', 'INVALID'],
    ['1,23', 'INVALID'],
    ['12,34.5', 'INVALID'],
    ['1 234', 'INVALID'],
    ['abc', 'INVALID'],
    ['Infinity', 'INVALID'],
    ['0x10', 'INVALID'],
    ['.', 'INVALID'],
    ['+5', 'INVALID'],
    ['0.005', 'TOO_MANY_DECIMALS'],
    ['1.234', 'TOO_MANY_DECIMALS'],
    ['-5', 'NEGATIVE'],
    ['₱-5', 'NEGATIVE'],
    ['99999999999999', 'TOO_LARGE'],
  ])('%j is rejected with %s', (text, reason) => {
    expect(reasonOf(() => parseMoney(text))).toBe(reason);
  });

  it('accepts negatives only when allowed', () => {
    expect(parseMoney('-5', { allowNegative: true })).toBe(-500);
    expect(parseMoney('-₱1,234.50', { allowNegative: true })).toBe(-123450);
    expect(parseMoney('−12.30', { allowNegative: true })).toBe(-1230);
  });

  it('accepts the largest safe amount and rejects one centavo more', () => {
    expect(parseMoney('90,071,992,547,409.91')).toBe(Number.MAX_SAFE_INTEGER);
    expect(reasonOf(() => parseMoney('90,071,992,547,409.92'))).toBe('TOO_LARGE');
  });

  it('treats null and undefined as empty', () => {
    expect(reasonOf(() => parseMoney(/** @type {any} */ (null)))).toBe('EMPTY');
    expect(reasonOf(() => parseMoney(/** @type {any} */ (undefined)))).toBe('EMPTY');
  });

  it('gives a plain, sentence-case message', () => {
    try {
      parseMoney('0.005');
    } catch (error) {
      const e = /** @type {MoneyParseError} */ (error);
      expect(e.name).toBe('MoneyParseError');
      expect(e.message).toMatch(/^[A-Z][^A-Z]*\.$/);
    }
  });
});
