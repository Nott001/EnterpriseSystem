import { afterEach, describe, expect, it, vi } from 'vitest';
import { createSession, session as singleton } from './session.js';
import { ApiError } from './errors.js';

const NOW = Date.parse('2026-11-30T00:00:00Z');

function meBody(overrides = {}) {
  return {
    user: { id: '01J0000000000000000000USER', type: 'user', username: 'ana.cruz', display_name: 'Ana Cruz' },
    permissions: ['self.profile', 'users.read'],
    session: {
      stage: 'complete',
      idle_expires_at: '2026-11-30T00:15:00Z',
      absolute_expires_at: '2026-11-30T12:00:00Z',
      reauth_until: null,
    },
    terminal: null,
    ...overrides,
  };
}

/** @param {(path: string) => any} answer */
function fakeApi(answer) {
  return {
    get: vi.fn(async (/** @type {string} */ path) => answer(path)),
    post: vi.fn(async () => ({ status: 204, data: null })),
  };
}

afterEach(() => {
  vi.useRealTimers();
});

describe('session', () => {
  it('starts signed out', () => {
    const s = createSession();
    expect(s.isAuthenticated()).toBe(false);
    expect(s.stage()).toBeNull();
    expect(s.user()).toBeNull();
    expect(s.can('users.read')).toBe(false);
    expect(s.mfaPending()).toBe(false);
    expect(s.expiresAt()).toBeNull();
  });

  it('exports a singleton with the same API', () => {
    expect(typeof singleton.load).toBe('function');
    expect(singleton.hasPermission('x')).toBe(false);
  });

  it('load maps /auth/me', async () => {
    const s = createSession();
    const api = fakeApi(() => ({ status: 200, data: meBody() }));
    s.attach(api);
    const me = await s.load();
    expect(api.get).toHaveBeenCalledWith('/auth/me', { skipAuthHandler: true });
    expect(me?.user.username).toBe('ana.cruz');
    expect(s.isAuthenticated()).toBe(true);
    expect(s.stage()).toBe('complete');
    expect(s.mfaPending()).toBe(false);
    expect(s.user()?.display_name).toBe('Ana Cruz');
  });

  it('keeps viewing_as from /auth/me, so the view-as banner and read-only pages see it (ADR 040)', async () => {
    const s = createSession();
    const viewing = { admin: { id: 'A1', display_name: 'Admin' }, expires_at: '2026-11-30T01:00:00Z' };
    s.attach(fakeApi(() => ({ status: 200, data: { ...meBody(), viewing_as: viewing } })));
    expect((await s.load())?.viewing_as).toEqual(viewing);
    s.attach(fakeApi(() => ({ status: 200, data: meBody() })));
    expect((await s.load())?.viewing_as).toBeNull();
  });

  it('can is true only for listed permissions; hasPermission is an alias', async () => {
    const s = createSession();
    s.attach(fakeApi(() => ({ data: meBody() })));
    await s.load();
    expect(s.can('users.read')).toBe(true);
    expect(s.hasPermission('users.read')).toBe(true);
    expect(s.can('users.manage')).toBe(false);
    expect(s.can('')).toBe(false);
  });

  it('can accepts "a|b" as either permission, like the API guards', async () => {
    const s = createSession();
    s.attach(fakeApi(() => ({ data: meBody() })));
    await s.load();
    expect(s.can('employees.read|users.read')).toBe(true);
    expect(s.hasPermission('users.read|employees.read')).toBe(true);
    expect(s.can('employees.read|employees.read_directory')).toBe(false);
    expect(s.can('|')).toBe(false);
  });

  it('a restricted stage counts as mfaPending', async () => {
    const s = createSession();
    s.attach(fakeApi(() => ({ data: meBody({ session: { ...meBody().session, stage: 'password_change' } }) })));
    await s.load();
    expect(s.isAuthenticated()).toBe(true);
    expect(s.stage()).toBe('password_change');
    expect(s.mfaPending()).toBe(true);
  });

  it('a 401 from load means signed out', async () => {
    const s = createSession();
    s.attach(fakeApi(() => ({ data: meBody() })));
    await s.load();
    s.attach(
      fakeApi(() => {
        throw new ApiError({ status: 401, code: 'UNAUTHENTICATED', title: 'Sign in.' });
      }),
    );
    expect(await s.load()).toBeNull();
    expect(s.isAuthenticated()).toBe(false);
    expect(s.can('users.read')).toBe(false);
  });

  it('a 429 from load waits for Retry-After and retries once instead of signing out', async () => {
    vi.useFakeTimers();
    const s = createSession();
    let calls = 0;
    const api = fakeApi(() => {
      calls += 1;
      if (calls === 1) throw new ApiError({ status: 429, code: 'RATE_LIMITED', title: 'Slow down.', retryAfter: 3 });
      return { data: meBody() };
    });
    s.attach(api);
    const loading = s.load();
    await vi.advanceTimersByTimeAsync(2_999);
    expect(api.get).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(1);
    expect(await loading).not.toBeNull();
    expect(api.get).toHaveBeenCalledTimes(2);
    expect(s.isAuthenticated()).toBe(true);
  });

  it('caps the 429 wait at 10 seconds and gives up after one retry', async () => {
    vi.useFakeTimers();
    const s = createSession();
    const api = fakeApi(() => {
      throw new ApiError({ status: 429, code: 'RATE_LIMITED', title: 'Slow down.', retryAfter: 60 });
    });
    s.attach(api);
    const loading = s.load();
    await vi.advanceTimersByTimeAsync(10_000);
    expect(await loading).toBeNull();
    expect(api.get).toHaveBeenCalledTimes(2);
  });

  it('a 429 without Retry-After retries after one second', async () => {
    vi.useFakeTimers();
    const s = createSession();
    let calls = 0;
    const api = fakeApi(() => {
      calls += 1;
      if (calls === 1) throw new ApiError({ status: 429, code: 'RATE_LIMITED', title: 'Slow down.' });
      return { data: meBody() };
    });
    s.attach(api);
    const loading = s.load();
    await vi.advanceTimersByTimeAsync(1_000);
    expect(await loading).not.toBeNull();
  });

  it('a 401 is not retried', async () => {
    const s = createSession();
    const api = fakeApi(() => {
      throw new ApiError({ status: 401, code: 'UNAUTHENTICATED', title: 'Sign in.', retryAfter: 1 });
    });
    s.attach(api);
    expect(await s.load()).toBeNull();
    expect(api.get).toHaveBeenCalledTimes(1);
  });

  it('a broken answer means signed out', async () => {
    const s = createSession();
    s.attach(fakeApi(() => ({ data: '<html>' })));
    expect(await s.load()).toBeNull();
  });

  it('shares one request between concurrent loads', async () => {
    const s = createSession();
    const api = fakeApi(() => ({ data: meBody() }));
    s.attach(api);
    await Promise.all([s.load(), s.load()]);
    expect(api.get).toHaveBeenCalledTimes(1);
  });

  it('logout posts /auth/logout, clears state and notifies subscribers', async () => {
    const s = createSession();
    const api = fakeApi(() => ({ data: meBody() }));
    s.attach(api);
    await s.load();
    const listener = vi.fn();
    const off = s.subscribe(listener);
    await s.logout();
    expect(api.post).toHaveBeenCalledWith('/auth/logout', undefined, { skipAuthHandler: true });
    expect(s.isAuthenticated()).toBe(false);
    expect(listener).toHaveBeenCalledWith(null, 'logout');
    off();
    await s.load();
    expect(listener).toHaveBeenCalledTimes(1);
  });

  it('logout still clears state when the server call fails', async () => {
    const s = createSession();
    const api = fakeApi(() => ({ data: meBody() }));
    api.post.mockRejectedValueOnce(new Error('offline'));
    s.attach(api);
    await s.load();
    await s.logout();
    expect(s.isAuthenticated()).toBe(false);
  });

  it('clear forgets the user and notifies once', async () => {
    const s = createSession();
    s.attach(fakeApi(() => ({ data: meBody() })));
    await s.load();
    const listener = vi.fn();
    s.subscribe(listener);
    s.clear();
    s.clear();
    expect(listener).toHaveBeenCalledTimes(1);
    expect(listener).toHaveBeenCalledWith(null, 'clear');
  });

  it('expiresAt is the earlier deadline and touch restarts the idle clock', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(NOW);
    const s = createSession();
    s.attach(fakeApi(() => ({ data: meBody() })));
    await s.load();
    expect(s.expiresAt()).toBe(Date.parse('2026-11-30T00:15:00Z'));
    vi.setSystemTime(NOW + 5 * 60_000);
    const listener = vi.fn();
    s.subscribe(listener);
    s.touch();
    expect(s.expiresAt()).toBe(Date.parse('2026-11-30T00:20:00Z'));
    expect(listener).toHaveBeenCalledWith(expect.anything(), 'touch');
  });

  it('the absolute deadline caps touch', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(Date.parse('2026-11-30T11:50:00Z'));
    const s = createSession();
    s.attach(
      fakeApi(() => ({ data: meBody({ session: { ...meBody().session, idle_expires_at: '2026-11-30T12:05:00Z' } }) })),
    );
    await s.load();
    s.touch();
    expect(s.expiresAt()).toBe(Date.parse('2026-11-30T12:00:00Z'));
  });

  it('touch does nothing while signed out', () => {
    const s = createSession();
    const listener = vi.fn();
    s.subscribe(listener);
    s.touch();
    expect(listener).not.toHaveBeenCalled();
  });
});
