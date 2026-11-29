// @ts-check
/**
 * History API router (01 §6): route table with lazy page modules, guards (auth → MFA →
 * permission), 401/403/404 pages, link interception, and accessible page changes.
 */
import { announce } from './a11y.js';
import { BEFORE_NAVIGATE, emit } from './events.js';

/**
 * A page module (01 §6). `render` may be async; `destroy` runs when the router leaves the page.
 * @typedef {object} Page
 * @property {string} [title]
 * @property {string | null} [permission]
 * @property {(container: HTMLElement, params: Record<string, string>) => void | Promise<void>} render
 * @property {() => void} [destroy]
 */

/**
 * A page object, or a loader resolving to a page object or a module whose default export is one.
 * @typedef {Page | (() => Promise<Page | { default: Page }>)} PageSource
 */

/**
 * @typedef {object} Route
 * @property {string} path e.g. `/employees/:id`
 * @property {string} title
 * @property {string | null} [permission] Permission code required, e.g. `employees.read`.
 * @property {boolean} [auth] Requires a signed-in user (default true).
 * @property {() => Promise<Page | { default: Page }>} lazy
 */

/**
 * @typedef {object} RouterSession
 * @property {() => boolean} isAuthenticated
 * @property {() => boolean} mfaPending
 * @property {(code: string) => boolean} hasPermission
 */

/**
 * @typedef {object} RouterPages
 * @property {PageSource} notFound
 * @property {PageSource} unauthorized
 * @property {PageSource} forbidden
 * @property {PageSource} [error] Shown when a page fails to load or render; without it the error propagates.
 */

/**
 * @typedef {object} CurrentRoute
 * @property {string} path pathname + search
 * @property {Route | null} route null for a guard, 404 or error page
 * @property {Record<string, string>} params
 */

/**
 * @typedef {object} Router
 * @property {() => Promise<void>} start Listens for clicks and history changes and renders the current URL.
 * @property {(path: string, options?: { replace?: boolean }) => Promise<boolean>} navigate
 *   Resolves false if a `BEFORE_NAVIGATE` listener cancelled.
 * @property {CurrentRoute | null} current
 * @property {() => void} stop Removes the router's listeners.
 */

/** @param {string} path */
function segmentsOf(path) {
  return path.split('/').filter(Boolean);
}

/**
 * @param {string[]} pattern
 * @param {string[]} actual
 * @returns {Record<string, string> | null}
 */
function matchSegments(pattern, actual) {
  if (pattern.length !== actual.length) return null;
  /** @type {Record<string, string>} */
  const params = {};
  for (let i = 0; i < pattern.length; i++) {
    const expected = pattern[i];
    if (expected.startsWith(':')) {
      try {
        params[expected.slice(1)] = decodeURIComponent(actual[i]);
      } catch {
        return null;
      }
    } else if (expected !== actual[i]) {
      return null;
    }
  }
  return params;
}

/**
 * @param {PageSource} source
 * @returns {Promise<Page>}
 */
async function resolvePage(source) {
  if (typeof source !== 'function') return source;
  const loaded = await source();
  return 'default' in loaded ? loaded.default : loaded;
}

/** @param {HTMLElement} outlet */
function focusHeading(outlet) {
  const heading = /** @type {HTMLElement | null} */ (outlet.querySelector('h1')) ?? outlet;
  if (!heading.hasAttribute('tabindex')) heading.setAttribute('tabindex', '-1');
  heading.focus();
}

function currentUrl() {
  return location.pathname + location.search + location.hash;
}

/**
 * @param {{ routes: Route[], outlet: HTMLElement, session: RouterSession, pages: RouterPages, appName: string }} options
 * @returns {Router}
 */
export function createRouter({ routes, outlet, session, pages, appName }) {
  const table = routes.map((route) => ({
    route: { permission: null, auth: true, ...route },
    pattern: segmentsOf(route.path),
  }));

  /** @type {Page | null} */
  let activePage = null;
  /** @type {CurrentRoute | null} */
  let current = null;
  let renderedUrl = '';
  let generation = 0;

  /** @param {string} pathname */
  function match(pathname) {
    const actual = segmentsOf(pathname);
    for (const entry of table) {
      const params = matchSegments(entry.pattern, actual);
      if (params) return { route: entry.route, params };
    }
    return null;
  }

  /**
   * Decides what to show for a pathname, applying guards in order.
   * @param {string} pathname
   * @returns {{ source: PageSource, title: string | null, route: Route | null, params: Record<string, string> }}
   */
  function resolve(pathname) {
    const found = match(pathname);
    if (!found) return { source: pages.notFound, title: null, route: null, params: {} };
    const { route, params } = found;
    if (route.auth && (!session.isAuthenticated() || session.mfaPending())) {
      return { source: pages.unauthorized, title: null, route: null, params: {} };
    }
    if (route.permission && !session.hasPermission(route.permission)) {
      return { source: pages.forbidden, title: null, route: null, params: {} };
    }
    return { source: route.lazy, title: route.title, route, params };
  }

  /**
   * @param {Page} page
   * @param {Record<string, string>} params
   */
  async function mount(page, params) {
    if (activePage?.destroy) {
      try {
        activePage.destroy();
      } catch (error) {
        // A failing destroy must not block the next page.
        console.error(error);
      }
    }
    activePage = page;
    outlet.replaceChildren();
    await page.render(outlet, params);
  }

  async function renderLocation() {
    const ticket = ++generation;
    const path = location.pathname + location.search;
    let target = resolve(location.pathname);
    let page;
    try {
      page = await resolvePage(target.source);
      if (ticket !== generation) return;
      current = { path, route: target.route, params: target.params };
      await mount(page, target.params);
    } catch (error) {
      if (ticket !== generation) return;
      if (!pages.error) throw error;
      console.error(error);
      target = { source: pages.error, title: null, route: null, params: {} };
      page = await resolvePage(pages.error);
      if (ticket !== generation) return;
      current = { path, route: null, params: {} };
      await mount(page, {});
    }
    if (ticket !== generation) return;
    renderedUrl = currentUrl();
    const title = target.title ?? page.title ?? '';
    document.title = title ? `${title} · ${appName}` : appName;
    focusHeading(outlet);
    if (title) announce(title);
  }

  /** @type {Router['navigate']} */
  async function navigate(path, { replace = false } = {}) {
    const url = new URL(path, location.href);
    if (url.origin !== location.origin) throw new Error('navigate() only handles same-origin paths');
    const to = url.pathname + url.search + url.hash;
    const from = currentUrl();
    if (!emit(window, BEFORE_NAVIGATE, { from, to })) return false;
    if (replace) history.replaceState(null, '', to);
    else if (to !== from) history.pushState(null, '', to);
    await renderLocation();
    return true;
  }

  /** @param {MouseEvent} event */
  function onClick(event) {
    if (event.defaultPrevented || event.button !== 0) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const origin = event.target instanceof Element ? event.target : null;
    const anchor = origin?.closest('a[href]');
    if (!(anchor instanceof HTMLAnchorElement)) return;
    if (anchor.hasAttribute('target') || anchor.hasAttribute('download')) return;
    if ((anchor.getAttribute('rel') ?? '').split(/\s+/).includes('external')) return;
    const url = new URL(anchor.href, location.href);
    if (url.origin !== location.origin) return;
    // In-page anchors (skip links) keep their native behaviour.
    if (url.hash && url.pathname === location.pathname && url.search === location.search) return;
    event.preventDefault();
    void navigate(url.pathname + url.search + url.hash);
  }

  function onPopState() {
    const to = currentUrl();
    if (!emit(window, BEFORE_NAVIGATE, { from: renderedUrl, to })) {
      // The browser already moved; put the page the user is staying on back in the address bar.
      history.pushState(null, '', renderedUrl);
      return;
    }
    void renderLocation();
  }

  return {
    async start() {
      document.addEventListener('click', onClick);
      window.addEventListener('popstate', onPopState);
      await renderLocation();
    },
    navigate,
    get current() {
      return current;
    },
    stop() {
      document.removeEventListener('click', onClick);
      window.removeEventListener('popstate', onPopState);
    },
  };
}
