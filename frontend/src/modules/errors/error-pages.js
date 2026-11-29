// @ts-check
/**
 * Error pages (spec 04): 401, 403, 404, 419, 429 and 500 as page modules. Each has an h1,
 * one plain sentence and one primary action: "Go to home", or "Try again" where retrying
 * can help. A trace ID passed as `?trace_id=` (e.g. from an ApiError) is shown so support
 * can find the request. Imported statically by main.js so they render even when lazy chunks
 * cannot load.
 */
import { html } from '../../core/html.js';

/** @typedef {import('../../core/router.js').Page} Page */

/** Paths the error pages are routed at (routes.js). */
export const ERROR_PATHS = ['/401', '/403', '/404', '/419', '/429', '/500'];

// Trace IDs are ULIDs or similar opaque tokens; anything else is not shown.
const TRACE_ID = /^[A-Za-z0-9_-]{1,64}$/;

/** @returns {string | null} */
function traceIdFromUrl() {
  const value = new URLSearchParams(location.search).get('trace_id');
  return value && TRACE_ID.test(value) ? value : null;
}

/**
 * "Try again": on an error route go back to where the user was (or home); when the error
 * page replaced the page in place, reload it.
 */
function tryAgain() {
  if (!ERROR_PATHS.includes(location.pathname)) {
    location.reload();
  } else if (history.length > 1) {
    history.back();
  } else {
    location.assign('/');
  }
}

/**
 * @param {{ title: string, message: string, icon: string, retry?: boolean }} options
 * @returns {Page}
 */
function errorPage({ title, message, icon, retry = false }) {
  return {
    title,
    permission: null,
    render(container) {
      const traceId = traceIdFromUrl();
      const action = retry
        ? html`<button type="button" class="btn btn--primary" data-retry>Try again</button>`
        : html`<a class="btn btn--primary" href="/">Go to home</a>`;
      const fragment = html`<section class="empty">
        <div class="empty__icon">
          <svg class="i i--xl" aria-hidden="true" focusable="false"><use href="/icons.svg#${icon}"></use></svg>
        </div>
        <h1 class="empty__title">${title}</h1>
        <p>${message}</p>
        ${traceId ? html`<p class="wrap-anywhere">Trace ID: <span class="num">${traceId}</span></p>` : null}
        <div class="btn-row" data-actions>${action}</div>
      </section>`;
      // TODO(lead): an `.empty__actions` rule in components.css would replace these two lines.
      const actions = /** @type {HTMLElement} */ (fragment.querySelector('[data-actions]'));
      actions.style.justifyContent = 'center';
      actions.style.marginTop = 'var(--space-6)';
      fragment.querySelector('[data-retry]')?.addEventListener('click', tryAgain);
      container.replaceChildren(fragment);
    },
    destroy() {},
  };
}

export const unauthorizedPage = errorPage({
  title: 'Please sign in',
  message: 'You need to sign in to see this page.',
  icon: 'i-lock',
});

export const forbiddenPage = errorPage({
  title: "You don't have access to this page",
  message: 'Ask your administrator for access if you need this page for your work.',
  icon: 'i-shield',
});

export const notFoundPage = errorPage({
  title: 'Page not found',
  message: 'Check the address, or go back to the home page.',
  icon: 'i-search',
});

export const sessionExpiredPage = errorPage({
  title: 'Your session expired',
  message: 'For your security we ended your session. Try again to continue.',
  icon: 'i-clock',
  retry: true,
});

export const tooManyRequestsPage = errorPage({
  title: 'Too many requests',
  message: 'Wait a moment, then try again.',
  icon: 'i-clock',
  retry: true,
});

export const serverErrorPage = errorPage({
  title: 'Something went wrong',
  message: 'We could not complete your request. Try again in a moment.',
  icon: 'i-alert',
  retry: true,
});
