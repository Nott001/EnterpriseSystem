import { describe, expect, it } from 'vitest';
import { DEFAULT_REGIONAL, formatDate, formatDateTime, formatMoney } from './regional.js';

const at = '2026-12-01T16:30:00Z'; // 2 Dec 2026, 00:30 in Manila

describe('regional formatting (ADR 026 item 11)', () => {
  it('formats dates in the configured timezone and pattern', () => {
    expect(formatDate(at, DEFAULT_REGIONAL)).toBe('Dec 2, 2026');
    expect(formatDate(at, { ...DEFAULT_REGIONAL, date_format: 'DD/MM/YYYY' })).toBe('02/12/2026');
    expect(formatDate(at, { ...DEFAULT_REGIONAL, date_format: 'MM/DD/YYYY' })).toBe('12/02/2026');
    expect(formatDate(at, { ...DEFAULT_REGIONAL, date_format: 'YYYY-MM-DD' })).toBe('2026-12-02');
    expect(formatDate(at, { ...DEFAULT_REGIONAL, timezone: 'UTC', date_format: 'YYYY-MM-DD' })).toBe('2026-12-01');
  });

  it('adds a 24-hour time for date-times', () => {
    expect(formatDateTime(at, DEFAULT_REGIONAL)).toBe('Dec 2, 2026 00:30');
  });

  it('shows money with the peso sign or the currency code', () => {
    expect(formatMoney(123450, DEFAULT_REGIONAL)).toBe('₱1,234.50');
    expect(formatMoney(-5, { ...DEFAULT_REGIONAL, currency_display: 'code' })).toBe('-PHP 0.05');
  });

  it('returns an empty string for a missing or invalid date', () => {
    expect(formatDate(null, DEFAULT_REGIONAL)).toBe('');
    expect(formatDate('not a date', DEFAULT_REGIONAL)).toBe('');
  });
});
