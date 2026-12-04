// @ts-check
/**
 * Current-user session (spec 05). Holds what `GET /auth/me` returned: the user, their
 * permission codes and the server session's stage and expiry times (ADR 018, ADR 021).
 *
 * - `attach(api)` gives the session the app's API client (main.js does this once).
 * - `load()` asks the server; any failure (401 included) means signed out, except a 429, which
 *   waits for Retry-After (at most 10 s) and asks once more, so a busy minute doesn't sign anyone out.
 * - `touch()` restarts the local idle clock after a server answer (api-client `onResponse`).
 * - Subscribers hear `(me, change)` with change `load` | `logout` | `clear` | `touch`.
 */
import { ApiError } from './errors.js';
import { DEFAULT_REGIONAL } from './regional.js';

/** Longest wait before retrying `/auth/me` after a 429, and the wait when Retry-After is absent. */
const MAX_RATE_LIMIT_WAIT_MS = 10_000;
const DEFAULT_RATE_LIMIT_WAIT_MS = 1_000;

/** @param {number} ms */
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** @typedef {import('./router.js').SessionStageName} SessionStageName */

/**
 * @typedef {object} UserRole
 * @property {string} code
 * @property {string} name
 */

/**
 * The `user` resource (spec 05 plan, Task 3).
 * @typedef {object} User
 * @property {string} id
 * @property {'user'} type
 * @property {string} username
 * @property {string} display_name
 * @property {string | null} email
 * @property {boolean} [has_avatar] A profile picture is on file (ADR 043); GET /me/avatar serves it.
 * @property {string} status
 * @property {UserRole[]} roles
 * @property {boolean} mfa_enrolled
 * @property {boolean} must_change_password
 * @property {string | null} locked_until
 * @property {string | null} last_login_at
 * @property {string | null} employee_id
 * @property {string} created_at
 * @property {string} updated_at
 */

/**
 * @typedef {object} SessionInfo
 * @property {SessionStageName} stage
 * @property {string} idle_expires_at ISO 8601 UTC
 * @property {string} absolute_expires_at ISO 8601 UTC
 * @property {string | null} reauth_until
 */

/**
 * @typedef {object} Me
 * @property {User} user
 * @property {string[]} permissions
 * @property {SessionInfo} session
 * @property {unknown} terminal
 * @property {import('./regional.js').Regional} regional Date and money display (spec 06).
 * @property {string} environment LOCAL, STAGING, PRODUCTION… (environment badge, spec 06).
 * @property {{ admin: { id: string, display_name: string }, expires_at: string } | null} viewing_as Set while an admin views as this user (ADR 040).
 */

/** @typedef {'load' | 'logout' | 'clear' | 'touch'} SessionChange */
/** @typedef {(me: Me | null, change: SessionChange) => void} SessionListener */

/**
 * @typedef {object} SessionApi
 * @property {(path: string, opts?: { skipAuthHandler?: boolean }) => Promise<{ data: any }>} get
 * @property {(path: string, body?: unknown, opts?: { skipAuthHandler?: boolean }) => Promise<{ data: any }>} post
 */

/**
 * @typedef {object} Session
 * @property {(api: SessionApi) => void} attach
 * @property {() => Promise<Me | null>} load Loads the current user; null when signed out.
 * @property {() => boolean} isAuthenticated
 * @property {() => SessionStageName | null} stage
 * @property {(code: string) => boolean} can True when granted; `a|b` means either (as the API's guards).
 * @property {(code: string) => boolean} hasPermission Alias of `can` (router, app-shell).
 * @property {() => boolean} mfaPending Signed in, but a sign-in step is still owed (stage ≠ complete).
 * @property {() => User | null} user
 * @property {() => Me | null} me
 * @property {() => Promise<void>} logout Ends the server session, then clears local state.
 * @property {() => void} clear Forgets the user locally (the server session is already gone).
 * @property {(fn: SessionListener) => () => void} subscribe
 * @property {() => void} touch Restarts the idle clock.
 * @property {() => number | null} expiresAt When the session ends (ms since epoch): the earlier of
 *   the idle and absolute deadlines; null when signed out.
 */

/** @param {unknown} value @returns {number | null} */
function parseTime(value) {
  if (typeof value !== 'string') return null;
  const ms = Date.parse(value);
  return Number.isNaN(ms) ? null : ms;
}

/** @param {any} data @returns {Me | null} */
function toMe(data) {
  if (!data || typeof data !== 'object' || !data.user || typeof data.user !== 'object') return null;
  const permissions = Array.isArray(data.permissions)
    ? data.permissions.filter((/** @type {unknown} */ p) => typeof p === 'string')
    : [];
  const info = data.session && typeof data.session === 'object' ? data.session : {};
  return {
    user: data.user,
    permissions,
    session: {
      stage: info.stage ?? 'complete',
      idle_expires_at: info.idle_expires_at ?? null,
      absolute_expires_at: info.absolute_expires_at ?? null,
      reauth_until: info.reauth_until ?? null,
    },
    terminal: data.terminal ?? null,
    regional: { ...DEFAULT_REGIONAL, ...(data.regional && typeof data.regional === 'object' ? data.regional : {}) },
    environment: typeof data.environment === 'string' ? data.environment : '',
    // "View as" (ADR 040 item 6): the banner, the read-only account page and the header read this.
    viewing_as: data.viewing_as && typeof data.viewing_as === 'object' ? data.viewing_as : null,
  };
}

/** @returns {Session} */
export function createSession() {
  /** @type {SessionApi | null} */
  let api = null;
  /** @type {Me | null} */
  let me = null;
  /** @type {Set<string>} */
  let granted = new Set();

  /** @param {string} code A permission, or alternatives `a|b`. */
  const allows = (code) => code.split('|').some((c) => c !== '' && granted.has(c));
  /** @type {number | null} idle timeout length in ms, learned from /auth/me */
  let idleMs = null;
  /** @type {number | null} */
  let idleDeadline = null;
  /** @type {number | null} */
  let absoluteDeadline = null;
  /** @type {Promise<Me | null> | null} */
  let inflight = null;
  /** @type {Set<SessionListener>} */
  const listeners = new Set();

  /** @param {SessionChange} change */
  const notify = (change) => {
    for (const fn of [...listeners]) {
      try {
        fn(me, change);
      } catch (error) {
        console.error(error);
      }
    }
  };

  /** @param {Me | null} next */
  const setMe = (next) => {
    me = next;
    granted = new Set(next?.permissions ?? []);
    const now = Date.now();
    idleDeadline = parseTime(next?.session.idle_expires_at);
    absoluteDeadline = parseTime(next?.session.absolute_expires_at);
    idleMs = idleDeadline === null ? null : Math.max(0, idleDeadline - now);
  };

  /** @type {Session} */
  const session = {
    attach(client) {
      api = client;
    },
    load() {
      if (inflight) return inflight;
      inflight = (async () => {
        /** @type {Me | null} */
        let next = null;
        if (api) {
          const client = api;
          const ask = async () => toMe((await client.get('/auth/me', { skipAuthHandler: true })).data);
          try {
            try {
              next = await ask();
            } catch (error) {
              // Rate limited: the session is fine, the server only wants us to slow down. Retry once.
              if (!(error instanceof ApiError) || error.status !== 429) throw error;
              const seconds = error.retryAfter;
              await wait(
                seconds === null ? DEFAULT_RATE_LIMIT_WAIT_MS : Math.min(seconds * 1000, MAX_RATE_LIMIT_WAIT_MS),
              );
              next = await ask();
            }
          } catch {
            // 401 (signed out), a network failure, a second 429 or a broken answer: treat as signed out.
            next = null;
          }
        }
        setMe(next);
        notify('load');
        return me;
      })().finally(() => {
        inflight = null;
      });
      return inflight;
    },
    isAuthenticated: () => me !== null,
    stage: () => me?.session.stage ?? null,
    can: (code) => allows(code),
    hasPermission: (code) => allows(code),
    mfaPending: () => me !== null && me.session.stage !== 'complete',
    user: () => me?.user ?? null,
    me: () => me,
    async logout() {
      try {
        await api?.post('/auth/logout', undefined, { skipAuthHandler: true });
      } catch {
        // Signed out locally either way; an expired server session is already gone.
      }
      setMe(null);
      notify('logout');
    },
    clear() {
      if (me === null) return;
      setMe(null);
      notify('clear');
    },
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
    touch() {
      if (me === null || idleMs === null) return;
      idleDeadline = Date.now() + idleMs;
      notify('touch');
    },
    expiresAt() {
      if (me === null) return null;
      const deadlines = [idleDeadline, absoluteDeadline].filter((d) => d !== null);
      return deadlines.length ? Math.min(...deadlines) : null;
    },
  };
  return session;
}

/** The app's session. */
export const session = createSession();
