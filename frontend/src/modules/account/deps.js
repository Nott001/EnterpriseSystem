// @ts-check
/**
 * Services the identity pages (My Account, user administration) need, handed over once by
 * main.js through `configureIdentityPages()`. Pages read them at render time, so the order in
 * which main.js creates the router and the API client does not matter. Tests pass their own
 * `getDeps` to the page factories instead.
 */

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
 */

/** @typedef {() => IdentityDeps} GetDeps */

/** @type {IdentityDeps | null} */
let configured = null;

/** @param {IdentityDeps} deps */
export function configureIdentityPages(deps) {
  configured = deps;
}

/** @type {GetDeps} */
export function identityDeps() {
  if (!configured) throw new Error('configureIdentityPages() must run before the identity pages render.');
  return configured;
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
