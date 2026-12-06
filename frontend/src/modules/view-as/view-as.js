// @ts-check
/**
 * "View as" (ADR 040 item 6): an admin sees the app as a non-privileged user, read-only, with personal data
 * masked by the server. `startViewAs` begins it from the employee list; `mountViewAsBanner` shows the sticky
 * "Viewing as … (read-only)" bar with "Return to my account" while it lasts. Both reload the app afterwards, so
 * the navigation, permissions and every cached page start fresh for the new point of view.
 */
import { html } from '../../core/html.js';

/** @typedef {{ post: (path: string, body?: unknown) => Promise<any>, del: (path: string) => Promise<any> }} ViewAsApi */

/** @param {string} path */
function reloadTo(path) {
  window.location.assign(path);
}

/**
 * Starts "view as" and reloads at `next` (default: the dashboard). The terminal list uses this to open the
 * register bound to the chosen terminal, so the viewed cashier's point of view needs no extra navigation.
 * @param {ViewAsApi} api
 * @param {string} userId
 * @param {(path: string) => void} [go]
 * @param {string} [next]
 */
export async function startViewAs(api, userId, go = reloadTo, next = '/') {
  await api.post(`/users/${encodeURIComponent(userId)}/view-as`);
  go(next);
}

/**
 * @param {ViewAsApi} api
 * @param {(path: string) => void} [go]
 */
export async function stopViewAs(api, go = reloadTo) {
  await api.del('/auth/view-as');
  go('/people/employees');
}

/** @param {unknown} iso */
function time(iso) {
  if (typeof iso !== 'string') return '';
  const at = new Date(iso);
  return Number.isNaN(at.getTime()) ? '' : at.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' });
}

/**
 * @param {{
 *   session: { me: () => any, subscribe: (fn: () => void) => () => void },
 *   api: ViewAsApi,
 *   host?: HTMLElement,
 *   go?: (path: string) => void,
 * }} options
 * @returns {() => void} stop
 */
export function mountViewAsBanner({ session, api, host = document.body, go = reloadTo }) {
  /** @type {HTMLElement | null} */
  let bar = null;
  const render = () => {
    const me = session.me();
    const viewing = me?.viewing_as;
    document.documentElement.toggleAttribute('data-view-as', Boolean(viewing));
    if (!viewing) {
      bar?.remove();
      bar = null;
      return;
    }
    const name = String(me.user?.display_name ?? 'this user');
    const fragment = html`<div class="view-as-bar" role="region" aria-label="Viewing as another user">
      <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-eye"></use></svg>
      <p class="view-as-bar__text">
        Viewing as <strong>${name}</strong> (read-only). Personal data is hidden. Ends at ${time(viewing.expires_at)}.
      </p>
      <button type="button" class="btn btn--neutral btn--sm" data-view-as-stop>Return to my account</button>
    </div>`;
    const next = /** @type {HTMLElement} */ (fragment.firstElementChild);
    next.querySelector('[data-view-as-stop]')?.addEventListener('click', async (event) => {
      const button = /** @type {HTMLButtonElement} */ (event.currentTarget);
      button.disabled = true;
      try {
        await stopViewAs(api, go);
      } catch {
        button.disabled = false;
      }
    });
    if (bar) bar.replaceWith(next);
    else host.append(next);
    bar = next;
  };
  render();
  const unsubscribe = session.subscribe(render);
  return () => {
    unsubscribe();
    bar?.remove();
    document.documentElement.removeAttribute('data-view-as');
  };
}
