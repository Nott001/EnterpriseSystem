// @ts-check
/**
 * `/privacy` (public): the current privacy notice with its version and publication date, or
 * "No privacy notice has been published yet." The body is the server's `body_html`, rebuilt by
 * `renderNotice` (allow-list, ADR 026 item 8).
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDate } from '../../core/regional.js';
import { session as appSession } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';
import { renderNotice } from './markdown.js';

/**
 * @typedef {object} PrivacyPageDeps
 * @property {Pick<import('../../core/api-client.js').ApiClient, 'get'>} api
 * @property {{ isAuthenticated: () => boolean, me: () => { regional?: import('../../core/regional.js').Regional } | null }} session
 */

/** @returns {PrivacyPageDeps} */
const defaultDeps = () => ({ api: getAppContext().api, session: appSession });

/**
 * @param {() => PrivacyPageDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createPrivacyPage(getDeps = defaultDeps) {
  let generation = 0;
  return {
    title: 'Privacy notice',
    permission: null,
    async render(container) {
      const ticket = ++generation;
      const { api, session } = getDeps();
      const back = session.isAuthenticated() ? null : html`<p><a href="/login">Back to sign in</a></p>`;
      container.replaceChildren(
        html`<div class="page-head"><h1 class="page-head__title">Privacy notice</h1></div>
          <div class="card">
            <div class="card__body stack" data-privacy-body aria-busy="true">
              <p class="text-muted">Loading the privacy notice…</p>
            </div>
          </div>`,
      );
      const body = /** @type {HTMLElement} */ (container.querySelector('[data-privacy-body]'));
      /** @type {DocumentFragment} */
      let content;
      try {
        const { data } = await api.get('/privacy/notice');
        const regional = session.me()?.regional ?? DEFAULT_REGIONAL;
        content = html`<p class="privacy-ack__meta">
            Version ${String(data.version)} · Published ${formatDate(data.published_at, regional)}
          </p>
          <div class="privacy-notice">${renderNotice(String(data.body_html ?? ''))}</div>
          ${back}`;
      } catch (error) {
        content =
          error instanceof ApiError && error.code === 'PRIVACY_NOTICE_NOT_PUBLISHED'
            ? html`<p>No privacy notice has been published yet.</p>
                ${back}`
            : html`<div class="alert alert--danger" role="alert">
                  <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
                  <span class="alert__text">We couldn't load the privacy notice. Reload the page to try again.</span>
                </div>
                ${back}`;
      }
      if (ticket !== generation) return;
      body.removeAttribute('aria-busy');
      body.replaceChildren(content);
    },
    destroy() {
      generation++;
    },
  };
}

export default createPrivacyPage();
