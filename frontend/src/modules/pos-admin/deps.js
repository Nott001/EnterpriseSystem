// @ts-check
/**
 * Services the POS admin pages need (spec 08). By default they come from the app context main.js sets up
 * plus the session singleton. Tests pass their own `getDeps` to the page factories.
 */
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/**
 * @typedef {object} PosAdminDeps
 * @property {ApiClient} api
 * @property {{ can: (code: string) => boolean }} session `a|b` means either.
 * @property {(path: string) => unknown} [navigate]
 * @property {(path: string) => void} [reloadTo] A full page load ("view as" starts fresh); tests stub it.
 */

/** @typedef {() => PosAdminDeps} GetPosAdminDeps */

/** @type {GetPosAdminDeps} */
export function posAdminDeps() {
  const { api, navigate } = getAppContext();
  return {
    api,
    session,
    navigate: (path) => navigate(path),
    reloadTo: (path) => window.location.assign(path),
  };
}

/**
 * Navigates in the SPA, else a history push the router picks up.
 * @param {PosAdminDeps} deps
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
