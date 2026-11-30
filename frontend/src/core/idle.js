// @ts-check
/**
 * Idle-timeout warning (spec 05, ADR 021, WCAG 2.2.1 Timing Adjustable).
 *
 * 60 s before the session ends (`session.expiresAt()`: the idle deadline from `/auth/me`,
 * restarted by every server answer, capped by the absolute deadline) an `app-modal` says
 * "Your session is about to expire" with "Stay signed in" (asks `GET /auth/me`, which counts as
 * activity) and "Sign out". Esc or Close also mean "Stay signed in".
 *
 * At the deadline it asks the server once more (another tab may have kept the session alive);
 * when the session is gone the app goes to `/login?reason=expired`.
 */
import '../components/app-modal.js';
import { html } from './html.js';

/** @typedef {import('./session.js').Session} Session */

/**
 * @typedef {object} IdleWatchOptions
 * @property {Pick<Session, 'subscribe' | 'expiresAt' | 'load' | 'logout' | 'isAuthenticated'>} session
 * @property {(path: string) => unknown} navigate
 * @property {HTMLElement} [host] Where the modal is attached (default `document.body`).
 * @property {number} [warnBeforeMs] Default 60 000.
 */

export const EXPIRED_PATH = '/login?reason=expired';

/**
 * Starts watching the session; returns `stop()`.
 * @param {IdleWatchOptions} options
 * @returns {{ stop: () => void }}
 */
export function startIdleWatch({ session, navigate, host = document.body, warnBeforeMs = 60_000 }) {
  /** @type {ReturnType<typeof setTimeout> | null} */
  let warnTimer = null;
  /** @type {ReturnType<typeof setTimeout> | null} */
  let expireTimer = null;
  /** @type {import('../components/app-modal.js').AppModal | null} */
  let modal = null;
  let busy = false;

  const clearTimers = () => {
    if (warnTimer) clearTimeout(warnTimer);
    if (expireTimer) clearTimeout(expireTimer);
    warnTimer = null;
    expireTimer = null;
  };

  const closeModal = () => {
    if (modal?.isOpen) modal.close('done');
  };

  const stayHere = async () => {
    if (busy) return;
    busy = true;
    try {
      // /auth/me counts as activity; the session notifies 'load' and the timers restart.
      const me = await session.load();
      closeModal();
      if (!me) void navigate(EXPIRED_PATH);
    } finally {
      busy = false;
    }
  };

  const signOut = async () => {
    if (busy) return;
    busy = true;
    try {
      closeModal();
      await session.logout();
      void navigate('/login');
    } finally {
      busy = false;
    }
  };

  const ensureModal = () => {
    if (modal) return modal;
    const fragment = html`<app-modal heading="Your session is about to expire" size="sm" data-idle-warning>
      <p>For your security, you will be signed out in about a minute because there has been no activity.</p>
      <div slot="footer" class="btn-row">
        <button type="button" class="btn btn--secondary" data-idle-signout>Sign out</button>
        <button type="button" class="btn btn--primary" data-idle-stay autofocus>Stay signed in</button>
      </div>
    </app-modal>`;
    modal = /** @type {import('../components/app-modal.js').AppModal} */ (fragment.firstElementChild);
    host.append(modal);
    modal.querySelector('[data-idle-stay]')?.addEventListener('click', () => void stayHere());
    modal.querySelector('[data-idle-signout]')?.addEventListener('click', () => void signOut());
    modal.addEventListener('app-modal-close', (event) => {
      const detail = /** @type {CustomEvent<{ returnValue: string }>} */ (event).detail;
      if (detail?.returnValue === 'cancel') void stayHere();
    });
    return modal;
  };

  const expire = async () => {
    const me = await session.load();
    if (me && session.isAuthenticated()) return; // still alive elsewhere; load() rescheduled us
    closeModal();
    void navigate(EXPIRED_PATH);
  };

  const schedule = () => {
    clearTimers();
    const deadline = session.expiresAt();
    if (deadline === null) {
      closeModal();
      return;
    }
    const left = deadline - Date.now();
    if (left - warnBeforeMs > 0) {
      closeModal();
      warnTimer = setTimeout(() => ensureModal().open(), left - warnBeforeMs);
    } else if (left > 0) {
      ensureModal().open();
    }
    expireTimer = setTimeout(() => void expire(), Math.max(0, left));
  };

  const unsubscribe = session.subscribe(() => schedule());
  schedule();

  return {
    stop() {
      unsubscribe();
      clearTimers();
      closeModal();
      modal?.remove();
      modal = null;
    },
  };
}
