import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { startIdleWatch, EXPIRED_PATH } from './idle.js';
import { createSession } from './session.js';
import { ApiError } from './errors.js';

const NOW = Date.parse('2026-11-30T00:00:00Z');
const MIN = 60_000;

/** @param {number} idleMinutesFromNow */
function meBody(idleMinutesFromNow) {
  return {
    user: { id: 'U1', type: 'user', username: 'ana.cruz', display_name: 'Ana Cruz' },
    permissions: [],
    session: {
      stage: 'complete',
      idle_expires_at: new Date(Date.now() + idleMinutesFromNow * MIN).toISOString(),
      absolute_expires_at: new Date(NOW + 12 * 60 * MIN).toISOString(),
      reauth_until: null,
    },
    terminal: null,
  };
}

const signedOut = () => {
  throw new ApiError({ status: 401, code: 'SESSION_EXPIRED', title: 'Your session expired.' });
};

/** @type {{ stop(): void } | null} */
let watch = null;

beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(NOW);
  document.body.replaceChildren();
});

afterEach(() => {
  watch?.stop();
  watch = null;
  vi.useRealTimers();
});

async function setup() {
  const session = createSession();
  /** @type {() => any} */
  let answer = () => ({ data: meBody(15) });
  const api = {
    get: vi.fn(async () => answer()),
    post: vi.fn(async () => ({ data: null })),
  };
  session.attach(api);
  await session.load();
  const navigate = vi.fn();
  watch = startIdleWatch({ session, navigate });
  return {
    session,
    api,
    navigate,
    /** @param {() => any} fn */
    answer: (fn) => {
      answer = fn;
    },
    dialog: () => /** @type {HTMLDialogElement | null} */ (document.querySelector('[data-idle-warning] dialog')),
  };
}

describe('idle warning', () => {
  it('appears 60 s before expiry, not earlier', async () => {
    const { dialog } = await setup();
    await vi.advanceTimersByTimeAsync(14 * MIN - 1000);
    expect(dialog()?.open ?? false).toBe(false);
    await vi.advanceTimersByTimeAsync(1000);
    expect(dialog()?.open).toBe(true);
    expect(document.querySelector('[data-idle-warning] .modal__title')?.textContent).toBe(
      'Your session is about to expire',
    );
    expect(document.activeElement?.textContent?.trim()).toBe('Stay signed in');
  });

  it('server activity (touch) pushes the warning back', async () => {
    const { session, dialog } = await setup();
    await vi.advanceTimersByTimeAsync(10 * MIN);
    session.touch();
    await vi.advanceTimersByTimeAsync(10 * MIN);
    expect(dialog()?.open ?? false).toBe(false);
    await vi.advanceTimersByTimeAsync(4 * MIN);
    expect(dialog()?.open).toBe(true);
  });

  it('"Stay signed in" calls /auth/me and resets the timer', async () => {
    const { api, dialog, navigate } = await setup();
    await vi.advanceTimersByTimeAsync(14 * MIN);
    expect(dialog()?.open).toBe(true);
    api.get.mockClear();
    /** @type {HTMLButtonElement} */ (document.querySelector('[data-idle-stay]')).click();
    await vi.advanceTimersByTimeAsync(0);
    expect(api.get).toHaveBeenCalledWith('/auth/me', { skipAuthHandler: true });
    expect(dialog()?.open).toBe(false);
    // The new idle deadline is 15 minutes from now: no expiry at the old deadline.
    await vi.advanceTimersByTimeAsync(2 * MIN);
    expect(navigate).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(12 * MIN);
    expect(dialog()?.open).toBe(true);
  });

  it('Esc counts as "Stay signed in"', async () => {
    const { api, dialog } = await setup();
    await vi.advanceTimersByTimeAsync(14 * MIN);
    api.get.mockClear();
    dialog()?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    await vi.advanceTimersByTimeAsync(0);
    expect(api.get).toHaveBeenCalledTimes(1);
  });

  it('"Sign out" logs out and goes to /login', async () => {
    const { api, navigate } = await setup();
    await vi.advanceTimersByTimeAsync(14 * MIN);
    /** @type {HTMLButtonElement} */ (document.querySelector('[data-idle-signout]')).click();
    await vi.advanceTimersByTimeAsync(0);
    expect(api.post).toHaveBeenCalledWith('/auth/logout', undefined, { skipAuthHandler: true });
    expect(navigate).toHaveBeenCalledWith('/login');
  });

  it('expiry navigates to /login?reason=expired', async () => {
    const { navigate, answer, session, dialog } = await setup();
    answer(signedOut);
    await vi.advanceTimersByTimeAsync(15 * MIN);
    expect(navigate).toHaveBeenCalledWith(EXPIRED_PATH);
    expect(EXPIRED_PATH).toBe('/login?reason=expired');
    expect(session.isAuthenticated()).toBe(false);
    expect(dialog()?.open ?? false).toBe(false);
  });

  it('does not expire when another tab kept the session alive', async () => {
    const { navigate } = await setup();
    await vi.advanceTimersByTimeAsync(15 * MIN);
    expect(navigate).not.toHaveBeenCalled();
  });

  it('stays quiet while signed out', async () => {
    const session = createSession();
    const navigate = vi.fn();
    watch = startIdleWatch({ session, navigate });
    await vi.advanceTimersByTimeAsync(60 * MIN);
    expect(navigate).not.toHaveBeenCalled();
    expect(document.querySelector('[data-idle-warning]')).toBeNull();
  });
});
