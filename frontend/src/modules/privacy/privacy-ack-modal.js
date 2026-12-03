// @ts-check
/**
 * Privacy notice acknowledgment (spec 06, ADR 026 items 9 and 13, Review Focus 3–4).
 *
 * `createPrivacyAck(deps).request()` shows an `app-modal` with the current notice and resolves
 * true once the user acknowledged it (or nothing is published any more), false when they signed
 * out instead. Concurrent calls share one modal.
 *
 * - The modal cannot be dismissed: it has no Close button, Esc and the dialog `cancel` event are
 *   swallowed, and it reopens if the browser closes it anyway.
 * - Acknowledge posts `{ version }` to `/me/privacy-acknowledgment`. A 409
 *   `PRIVACY_NOTICE_OUTDATED` (a newer notice was published meanwhile) reloads the text and says
 *   so; a 404 `PRIVACY_NOTICE_NOT_PUBLISHED` means there is nothing left to acknowledge.
 * - Sign out ends the session and goes to `/login?reason=signed-out`.
 * - "Open the full notice in a new tab" links to the public `/privacy` page.
 */
import '../../components/app-modal.js';
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDate } from '../../core/regional.js';
import { renderNotice } from './markdown.js';

/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

/**
 * @typedef {object} PrivacyAckDeps
 * @property {Pick<import('../../core/api-client.js').ApiClient, 'get' | 'post'>} api
 * @property {{ logout: () => Promise<void>, me: () => { regional?: import('../../core/regional.js').Regional, viewing_as?: unknown } | null }} session
 * @property {(path: string) => unknown} navigate
 * @property {HTMLElement} [host] Where the modal is attached (default `document.body`).
 */

/**
 * @typedef {object} PrivacyNotice
 * @property {number} version
 * @property {string} published_at
 * @property {string} body_html
 */

const LOAD_ERROR = "We couldn't load the privacy notice. Check your connection and try again.";
const OUTDATED =
  'A new version of the privacy notice was published while you were reading. Read it below, then acknowledge it.';
const GENERIC_ERROR = 'Something went wrong. Try again.';

/** @param {unknown} error */
const notPublished = (error) => error instanceof ApiError && error.code === 'PRIVACY_NOTICE_NOT_PUBLISHED';

/**
 * @param {PrivacyAckDeps} deps
 * @returns {{ request: () => Promise<boolean> }}
 */
export function createPrivacyAck({ api, session, navigate, host = document.body }) {
  /** @type {Promise<boolean> | null} */
  let inflight = null;

  /** @returns {Promise<PrivacyNotice | null>} null when nothing is published */
  async function fetchNotice() {
    try {
      const { data } = await api.get('/privacy/notice');
      return /** @type {PrivacyNotice} */ (data);
    } catch (error) {
      if (notPublished(error)) return null;
      throw error;
    }
  }

  /** @returns {Promise<boolean>} */
  async function run() {
    /** @type {PrivacyNotice | null} */
    let notice = null;
    /** @type {unknown} */
    let firstError = null;
    try {
      notice = await fetchNotice();
      if (!notice) return true;
    } catch (error) {
      firstError = error;
    }

    return new Promise((resolve) => {
      let settled = false;
      let busy = false;
      const fragment = html`<app-modal heading="Privacy notice" size="lg" data-privacy-ack>
        <p>To keep using the system, read the privacy notice and acknowledge it.</p>
        <div class="alert alert--danger" role="alert" data-ack-error hidden>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
          <div class="alert__text">
            <span data-ack-error-text></span>
            <button type="button" class="btn btn--secondary" data-retry hidden>Try again</button>
          </div>
        </div>
        <p class="privacy-ack__status" role="status" data-ack-status></p>
        <p class="privacy-ack__meta" data-notice-meta></p>
        <div class="privacy-notice" tabindex="0" role="region" aria-label="Privacy notice text" data-notice-body></div>
        <p>
          <a href="/privacy" target="_blank" rel="noopener noreferrer" data-full-notice
            >Open the full notice in a new tab</a
          >
        </p>
        <div slot="footer" class="btn-row">
          <button type="button" class="btn btn--secondary" data-signout>Sign out</button>
          <button type="button" class="btn btn--primary" data-ack>Acknowledge</button>
        </div>
      </app-modal>`;
      const modal = /** @type {AppModal} */ (fragment.firstElementChild);
      // Not dismissible: swallow Esc and `cancel` before app-modal's own handlers see them.
      modal.addEventListener(
        'keydown',
        (event) => {
          if (event.key !== 'Escape') return;
          event.preventDefault();
          event.stopPropagation();
        },
        true,
      );
      modal.addEventListener(
        'cancel',
        (event) => {
          event.preventDefault();
          event.stopImmediatePropagation();
        },
        true,
      );
      host.append(modal);
      modal.querySelector('[data-modal-close]')?.remove();

      const q = (/** @type {string} */ s) => /** @type {HTMLElement} */ (modal.querySelector(s));
      const ackButton = /** @type {HTMLButtonElement} */ (q('[data-ack]'));
      const signOutButton = /** @type {HTMLButtonElement} */ (q('[data-signout]'));
      const errorBox = q('[data-ack-error]');
      const retryButton = q('[data-retry]');
      const status = q('[data-ack-status]');

      /** @param {string} text @param {boolean} [retry] */
      const showError = (text, retry = false) => {
        q('[data-ack-error-text]').textContent = text;
        retryButton.hidden = !retry;
        errorBox.hidden = false;
      };
      const hideError = () => {
        errorBox.hidden = true;
      };

      /** @param {PrivacyNotice | null} next */
      const show = (next) => {
        notice = next;
        const regional = session.me()?.regional ?? DEFAULT_REGIONAL;
        q('[data-notice-meta]').textContent = next
          ? `Version ${next.version} · Published ${formatDate(next.published_at, regional)}`
          : '';
        q('[data-notice-body]').replaceChildren(next ? renderNotice(next.body_html) : '');
        ackButton.disabled = !next;
      };

      /** @param {boolean} value */
      const finish = (value) => {
        if (settled) return;
        settled = true;
        modal.close('done');
        modal.remove();
        resolve(value);
      };

      const reload = async () => {
        hideError();
        try {
          const next = await fetchNotice();
          if (!next) {
            finish(true);
            return false;
          }
          show(next);
          return true;
        } catch {
          show(null);
          showError(LOAD_ERROR, true);
          return false;
        }
      };

      modal.addEventListener('app-modal-close', () => {
        if (!settled) queueMicrotask(() => !settled && modal.open());
      });

      retryButton.addEventListener('click', () => void reload());

      ackButton.addEventListener('click', async () => {
        if (busy || !notice) return;
        busy = true;
        ackButton.disabled = true;
        hideError();
        try {
          await api.post('/me/privacy-acknowledgment', { version: notice.version });
          finish(true);
        } catch (error) {
          if (notPublished(error)) {
            finish(true);
          } else if (error instanceof ApiError && error.code === 'PRIVACY_NOTICE_OUTDATED') {
            if (await reload()) {
              status.textContent = OUTDATED;
              announce(OUTDATED);
              q('[data-notice-body]').focus();
            }
          } else {
            showError(error instanceof ApiError && error.status !== 0 ? error.title || GENERIC_ERROR : LOAD_ERROR);
          }
        } finally {
          busy = false;
          if (!settled) ackButton.disabled = !notice;
        }
      });

      signOutButton.addEventListener('click', async () => {
        if (busy) return;
        busy = true;
        signOutButton.disabled = true;
        try {
          await session.logout();
        } finally {
          finish(false);
          void navigate('/login?reason=signed-out');
        }
      });

      show(notice);
      if (firstError) showError(LOAD_ERROR, true);
      modal.open();
    });
  }

  return {
    request() {
      inflight ??= run().finally(() => {
        inflight = null;
      });
      return inflight;
    },
  };
}
