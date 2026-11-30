import { describe, expect, it } from 'vitest';
import { RateParseError, formatPpm, parsePercent } from './rate.js';

/**
 * @param {() => unknown} fn
 * @returns {string | undefined}
 */
function reasonOf(fn) {
  try {
    fn();
  } catch (error) {
    expect(error).toBeInstanceOf(RateParseError);
    return /** @type {RateParseError} */ (error).reason;
  }
  return undefined;
}

describe('formatPpm', () => {
  it.each([
    [300000, '30%'],
    [13750, '1.375%'],
    [0, '0%'],
    [1, '0.0001%'],
    [1000000, '100%'],
    [125000, '12.5%'],
    [1500000, '150%'],
    [-25000, '-2.5%'],
  ])('%i -> %s', (ppm, expected) => {
    expect(formatPpm(ppm)).toBe(expected);
  });

  it('rejects non-integers', () => {
    expect(() => formatPpm(1.5)).toThrow(new RangeError('Unsafe integer'));
  });
});

describe('parsePercent', () => {
  it.each([
    ['1.375', 13750],
    ['30', 300000],
    ['30%', 300000],
    [' 12.5 % ', 125000],
    ['0', 0],
    ['100', 1000000],
    ['0.0001', 1],
    ['３０', 300000],
    ['.5', 5000],
  ])('%j -> %i', (text, expected) => {
    expect(parsePercent(text)).toBe(expected);
  });

  it.each([
    ['', 'EMPTY'],
    ['%', 'INVALID'],
    ['1e2', 'INVALID'],
    ['1,5', 'INVALID'],
    ['abc', 'INVALID'],
    ['1.23456', 'TOO_MANY_DECIMALS'],
    ['-5', 'NEGATIVE'],
    ['101', 'TOO_LARGE'],
    ['100.0001', 'TOO_LARGE'],
  ])('%j is rejected with %s', (text, reason) => {
    expect(reasonOf(() => parsePercent(text))).toBe(reason);
  });

  it('allows rates above 100% only when asked', () => {
    expect(parsePercent('101', { allowAbove100: true })).toBe(1010000);
    expect(reasonOf(() => parsePercent('99999999999999', { allowAbove100: true }))).toBe('TOO_LARGE');
  });
});
