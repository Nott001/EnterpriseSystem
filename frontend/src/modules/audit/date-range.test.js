import { describe, expect, it } from 'vitest';
import { dayRangeToUtc, todayIn, zonedDayStart } from './date-range.js';

describe('dayRangeToUtc', () => {
  it('turns Manila calendar days into a half-open UTC range', () => {
    expect(dayRangeToUtc('2026-11-01', '2026-11-30', 'Asia/Manila')).toEqual({
      from: '2026-10-31T16:00:00Z',
      to: '2026-11-30T16:00:00Z',
    });
  });

  it('covers a single day', () => {
    expect(dayRangeToUtc('2026-11-30', '2026-11-30', 'UTC')).toEqual({
      from: '2026-11-30T00:00:00Z',
      to: '2026-12-01T00:00:00Z',
    });
  });

  it('follows daylight saving changes', () => {
    // New York moves from UTC-5 to UTC-4 on 2026-03-08.
    expect(dayRangeToUtc('2026-03-08', '2026-03-08', 'America/New_York')).toEqual({
      from: '2026-03-08T05:00:00Z',
      to: '2026-03-09T04:00:00Z',
    });
  });

  it('leaves out a missing end', () => {
    expect(dayRangeToUtc('', '2026-01-31', 'Asia/Manila')).toEqual({ from: undefined, to: '2026-01-31T16:00:00Z' });
    expect(dayRangeToUtc('2026-01-01', '', 'Asia/Manila')).toEqual({ from: '2025-12-31T16:00:00Z', to: undefined });
  });

  it('rolls over months and years for the day after the end', () => {
    expect(dayRangeToUtc('2026-12-31', '2026-12-31', 'UTC').to).toBe('2027-01-01T00:00:00Z');
  });

  it('rejects malformed dates', () => {
    expect(() => zonedDayStart('2026-13-01', 'UTC')).toThrow();
    expect(() => zonedDayStart('yesterday', 'UTC')).toThrow();
  });
});

describe('todayIn', () => {
  it('gives the calendar day in the time zone', () => {
    const at = Date.parse('2026-11-30T17:00:00Z');
    expect(todayIn('Asia/Manila', at)).toBe('2026-12-01');
    expect(todayIn('UTC', at)).toBe('2026-11-30');
  });
});
