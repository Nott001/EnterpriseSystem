// @ts-check
/**
 * Services the identity pages (My Account, user administration) need. By default they come from
 * the app context main.js sets up; `configureIdentityPages()` can override them. Pages read them at render time, so the order in
 * which main.js creates the router and the API client does not matter. Tests pass their own
 * `getDeps` to the page factories instead.
 */

import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/**
 * The Task 6 session surface these pages use.
 * @typedef {object} IdentitySession
 * @property {(code: string) => boolean} can
 * @property {() => any} user The `/auth/me` user resource, or null.
 * @property {() => Promise<any>} [load] Reloads `/auth/me` (after MFA or profile changes).
 */

/**
 * @typedef {object} IdentityDeps
 * @property {ApiClient} api
 * @property {IdentitySession} session
 * @property {(path: string) => unknown} [navigate] The router's navigate; defaults to a history push.
 * @property {(path: string) => void} [reloadTo] A full page load ("view as" starts fresh); tests pass a spy.
 */

/** @typedef {() => IdentityDeps} GetDeps */

/** @type {IdentityDeps | null} */
let configured = null;

/** @param {IdentityDeps} deps */
export function configureIdentityPages(deps) {
  configured = deps;
}

/**
 * The configured services, else the app context that main.js sets up (`setAppContext`) plus the
 * session singleton.
 * @type {GetDeps}
 */
export function identityDeps() {
  if (configured) return configured;
  const { api, navigate } = getAppContext();
  return { api, session, navigate: (path) => navigate(path) };
}

/**
 * Navigates in the SPA: the configured router, else a history push the router picks up
 * through its popstate listener.
 * @param {IdentityDeps} deps
 * @param {string} path
 */
export function goTo(deps, path) {
  if (deps.navigate) {
    void deps.navigate(path);
    return;
  }
  history.pushState(null, '', path);
  window.dispatchEvent(new PopStateEvent('popstate'));
}
