// @ts-check
/**
 * History API router (01 §6): route table with lazy page modules, guards, 403/404 pages, link
 * interception, and accessible page changes.
 *
 * Guards (spec 05), in order:
 * - a session in a restricted sign-in stage (ADR 018) goes to that stage's step page, except on
 *   public pages;
 * - a signed-out visitor on an `auth` route goes to `/login?next=<path>`;
 * - a `guest` page (`/login`, password reset) or a step page the session no longer needs sends a
 *   fully signed-in user to `safeNext(next)`;
 * - a missing permission shows the 403 page, or redirects to the route's `forbiddenRedirect`
 *   (spec 06: `/` sends a user without `dashboard.view` to `/account`).
 */
import { announce } from './a11y.js';
import { BEFORE_NAVIGATE, NAVIGATED, emit } from './events.js';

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
 * @property {boolean} [guest] A page for signed-out visitors (`/login`): a signed-in user goes to `next`.
 * @property {RestrictedStage} [step] The sign-in step this page completes (ADR 018).
 * @property {string} [forbiddenRedirect] A signed-in user without `permission` goes here instead of
 *   seeing the 403 page.
 * @property {() => Promise<Page | { default: Page }>} lazy
 */

/** @typedef {'pending_mfa' | 'password_change' | 'mfa_enrollment'} RestrictedStage */
/** @typedef {RestrictedStage | 'complete'} SessionStageName */

/**
 * @typedef {object} RouterSession
 * @property {() => boolean} isAuthenticated
 * @property {() => boolean} mfaPending
 * @property {(code: string) => boolean} hasPermission
 * @property {() => SessionStageName | null} [stage]
 */

/**
 * @typedef {object} RouterPages
 * @property {PageSource} notFound
 * @property {PageSource} [unauthorized] Kept for the `/401` route; guards redirect to `/login` instead.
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

const SAFE_NEXT_BASE = 'https://app.invalid';
// eslint-disable-next-line no-control-regex
const UNSAFE_CHARS = /[\u0000-\u001f\u007f\\]/;

/**
 * True when `next` is a same-origin relative path that is safe to redirect to after sign-in
 * (Review Focus 4): it starts with a single `/`, has no backslash or control character, even
 * once percent-decoded, and resolves to the app's own origin.
 * @param {unknown} next
 * @returns {next is string}
 */
export function isSafeNext(next) {
  if (typeof next !== 'string' || !next.startsWith('/')) return false;
  let decoded;
  try {
    decoded = decodeURIComponent(next);
  } catch {
    return false;
  }
  for (const candidate of [next, decoded]) {
    if (candidate.startsWith('//') || UNSAFE_CHARS.test(candidate)) return false;
  }
  try {
    return new URL(next, SAFE_NEXT_BASE).origin === SAFE_NEXT_BASE;
  } catch {
    return false;
  }
}

/**
 * `next` when it is safe (see `isSafeNext`), otherwise `/`.
 * @param {string | null | undefined} next
 * @returns {string}
 */
export function safeNext(next) {
  return isSafeNext(next) ? next : '/';
}

/** @type {Record<RestrictedStage, string>} */
const DEFAULT_STEP_PATHS = {
  pending_mfa: '/login/mfa',
  password_change: '/login/change-password',
  mfa_enrollment: '/login/enroll-mfa',
};
const MAX_REDIRECTS = 5;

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
 * @typedef {{ source: PageSource, title: string | null, route: Route | null, params: Record<string, string> }} Resolved
 */

/**
 * @param {{ routes: Route[], outlet: HTMLElement, session: RouterSession, pages: RouterPages, appName: string, loginPath?: string }} options
 * @returns {Router}
 */
export function createRouter({ routes, outlet, session, pages, appName, loginPath = '/login' }) {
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

  /** @returns {SessionStageName | null} */
  function currentStage() {
    if (!session.isAuthenticated()) return null;
    const stage = session.stage?.();
    if (stage) return stage;
    return session.mfaPending() ? 'pending_mfa' : 'complete';
  }

  /** @param {RestrictedStage} stage */
  function stepPath(stage) {
    return table.find((entry) => entry.route.step === stage)?.route.path ?? DEFAULT_STEP_PATHS[stage];
  }

  /**
   * @param {string} path
   * @param {string | null} next
   */
  function withNext(path, next) {
    return next && next !== '/' && isSafeNext(next) ? `${path}?next=${encodeURIComponent(next)}` : path;
  }

  /**
   * Decides what to show for the current URL, applying guards in order. A string is a redirect.
   * @param {string} pathname
   * @param {string} search
   * @returns {Resolved | string}
   */
  function resolve(pathname, search) {
    const found = match(pathname);
    if (!found) return { source: pages.notFound, title: null, route: null, params: {} };
    const { route, params } = found;
    const stage = currentStage();
    const flowPage = Boolean(route.guest || route.step);
    // Where to go after sign-in: a flow page passes its own `next` along; any other page is itself the target.
    const next = flowPage ? new URLSearchParams(search).get('next') : pathname + search;

    if (stage && stage !== 'complete') {
      if (route.step === stage) return { source: route.lazy, title: route.title, route, params };
      if (route.auth || flowPage) return withNext(stepPath(stage), next);
    } else if (stage === 'complete') {
      if (flowPage) return safeNext(next);
    } else {
      if (route.auth) return withNext(loginPath, next);
      // A pending MFA login is not a signed-in session yet (ADR 018), so its step page stays open.
      if (route.step && route.step !== 'pending_mfa') return withNext(loginPath, next);
    }
    if (route.permission && !session.hasPermission(route.permission)) {
      if (route.forbiddenRedirect && route.forbiddenRedirect !== pathname) return route.forbiddenRedirect;
      return { source: pages.forbidden, title: null, route: null, params: {} };
    }
    return { source: route.lazy, title: route.title, route, params };
  }

  /** Resolves the current URL, following guard redirects with `history.replaceState`. */
  function resolveLocation() {
    for (let hops = 0; hops < MAX_REDIRECTS; hops++) {
      const target = resolve(location.pathname, location.search);
      if (typeof target !== 'string') return target;
      history.replaceState(null, '', target);
    }
    throw new Error('Too many guard redirects');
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
    // Guard redirects rewrite the address bar first, so `path` is the page actually shown.
    let target = resolveLocation();
    const path = location.pathname + location.search;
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
    emit(window, NAVIGATED, { path: location.pathname });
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
