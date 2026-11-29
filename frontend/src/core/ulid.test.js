import { beforeEach, describe, expect, it, vi } from 'vitest';
import { newIdempotencyKey } from './idempotency.js';

/** @type {() => string} */
let ulid;

// A fresh module per test, so the monotonic state of one test cannot leak into the next.
beforeEach(async () => {
  vi.resetModules();
  ({ ulid } = await import('./ulid.js'));
});

const CROCKFORD = /^[0-9A-HJKMNP-TV-Z]{26}$/;

describe('ulid', () => {
  it('is 26 Crockford base32 characters', () => {
    const id = ulid();
    expect(id).toHaveLength(26);
    expect(id).toMatch(CROCKFORD);
  });

  it('encodes the current time in the first 10 characters', () => {
    vi.spyOn(Date, 'now').mockReturnValue(1_700_000_000_000);
    // 1_700_000_000_000 in Crockford base32, 10 chars.
    expect(ulid().slice(0, 10)).toBe('01HF7YAT00');
  });

  it('is strictly increasing over 1,000 calls in one millisecond', () => {
    vi.spyOn(Date, 'now').mockReturnValue(1_800_000_000_000);
    const ids = Array.from({ length: 1000 }, () => ulid());
    for (let i = 1; i < ids.length; i++) {
      expect(ids[i] > ids[i - 1]).toBe(true);
    }
    expect(new Set(ids.map((id) => id.slice(0, 10))).size).toBe(1);
  });

  it('stays increasing when the clock goes backwards', () => {
    const now = vi.spyOn(Date, 'now').mockReturnValue(1_900_000_000_000);
    const first = ulid();
    now.mockReturnValue(1_899_999_999_000);
    expect(ulid() > first).toBe(true);
  });

  it('uses crypto.getRandomValues', () => {
    const spy = vi.spyOn(globalThis.crypto, 'getRandomValues');
    vi.spyOn(Date, 'now').mockReturnValue(2_000_000_000_000);
    ulid();
    expect(spy).toHaveBeenCalled();
  });
});

describe('newIdempotencyKey', () => {
  it('returns a fresh ULID each time', () => {
    const a = newIdempotencyKey();
    const b = newIdempotencyKey();
    expect(a).toMatch(CROCKFORD);
    expect(b).toMatch(CROCKFORD);
    expect(a).not.toBe(b);
  });
});
