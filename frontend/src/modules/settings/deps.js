// @ts-check
/**
 * Services the Settings and Audit log pages need (spec 06). By default they come from the app
 * context main.js sets up plus the session singleton; `configureAdminPages()` adds options such
 * as `renderHtml` (the privacy module's `renderNotice`). Tests pass their own `getDeps`.
 */
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */
/**
 * Multipart uploads and file downloads: the app's API client in `raw` mode, so CSRF, step-up,
 * privacy acknowledgment and session expiry behave as for every other request.
 * @typedef {(method: string, path: string, opts?: { body?: FormData | Record<string, unknown>, accept?: string }) => Promise<Response>} RawRequest
 */

/**
 * @typedef {object} AdminSession
 * @property {(code: string) => boolean} can
 * @property {() => any} [me] The `/auth/me` answer; its `regional.timezone` drives date filters.
 * @property {() => Promise<any>} [load] Reloads `/auth/me` (after the regional or security settings change).
 */

/**
 * @typedef {object} AdminDeps
 * @property {ApiClient} api
 * @property {AdminSession} session
 * @property {RawRequest} raw Multipart uploads and file downloads.
 * @property {(html: string) => DocumentFragment} [renderHtml] Renders the server's sanitised notice HTML.
 */

/** @typedef {() => AdminDeps} GetAdminDeps */

/** @type {{ renderHtml?: (html: string) => DocumentFragment }} */
let options = {};

/** @param {{ renderHtml?: (html: string) => DocumentFragment }} value */
export function configureAdminPages(value) {
  options = { ...options, ...value };
}

/** @type {GetAdminDeps} */
export function adminDeps() {
  const { api } = getAppContext();
  return { api, session, raw: rawRequestFrom(api), renderHtml: options.renderHtml };
}

/**
 * @param {ApiClient} api
 * @returns {RawRequest}
 */
export function rawRequestFrom(api) {
  return async (method, path, opts = {}) => {
    const result = await api.request(method, path, { body: opts.body, accept: opts.accept, raw: true });
    return /** @type {Response} */ (result.response);
  };
}

/**
 * The company time zone from `/auth/me`, else Asia/Manila.
 * @param {AdminSession} s
 */
export function timezoneOf(s) {
  const tz = s.me?.()?.regional?.timezone;
  return typeof tz === 'string' && tz ? tz : 'Asia/Manila';
}
