// @ts-check
/**
 * Services the People pages need (spec 07). By default they come from the app context main.js
 * sets up plus the session singleton. Tests pass their own `getDeps` to the page factories.
 */
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/**
 * Multipart uploads and file downloads through the app's API client in `raw` mode, so CSRF,
 * step-up, privacy acknowledgment and session expiry behave as for every other request.
 * @typedef {(method: string, path: string, opts?: { body?: FormData | Record<string, unknown>, query?: Record<string, unknown>, accept?: string }) => Promise<Response>} RawRequest
 */

/**
 * @typedef {object} PeopleSession
 * @property {(code: string) => boolean} can `a|b` means either.
 * @property {() => any} [me] The `/auth/me` answer (regional settings).
 */

/**
 * @typedef {object} PeopleDeps
 * @property {ApiClient} api
 * @property {PeopleSession} session
 * @property {RawRequest} raw
 * @property {(path: string) => unknown} [navigate]
 * @property {(path: string) => void} [reloadTo] Full reload to a path ("view as"); tests stub it.
 */

/** @typedef {() => PeopleDeps} GetPeopleDeps */

/** @type {GetPeopleDeps} */
export function peopleDeps() {
  const { api, navigate } = getAppContext();
  return {
    api,
    session,
    navigate: (path) => navigate(path),
    raw: async (method, path, opts = {}) => {
      const result = await api.request(method, path, {
        body: opts.body,
        query: opts.query,
        accept: opts.accept,
        raw: true,
      });
      return /** @type {Response} */ (result.response);
    },
  };
}

/**
 * Navigates in the SPA, else a history push the router picks up.
 * @param {PeopleDeps} deps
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
