// @ts-check
/**
 * Services the Settings and Audit log pages need (spec 06). By default they come from the app
 * context main.js sets up plus the session singleton; `configureAdminPages()` adds options such
 * as `renderHtml` (the privacy module's `renderNotice`). Tests pass their own `getDeps`.
 */
import { requestReauth } from '../../components/app-reauth-dialog.js';
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';
import { createRawRequest } from './raw-request.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */
/** @typedef {import('./raw-request.js').RawRequest} RawRequest */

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
/** @type {RawRequest | null} */
let raw = null;

/** @param {{ renderHtml?: (html: string) => DocumentFragment }} value */
export function configureAdminPages(value) {
  options = { ...options, ...value };
}

/** @type {GetAdminDeps} */
export function adminDeps() {
  const { api } = getAppContext();
  raw ??= createRawRequest({
    onResponse: () => session.touch(),
    onReauthRequired: () => requestReauth({ api, mfaEnrolled: Boolean(session.user()?.mfa_enrolled) }),
  });
  return { api, session, raw, renderHtml: options.renderHtml };
}

/**
 * The company time zone from `/auth/me`, else Asia/Manila.
 * @param {AdminSession} s
 */
export function timezoneOf(s) {
  const tz = s.me?.()?.regional?.timezone;
  return typeof tz === 'string' && tz ? tz : 'Asia/Manila';
}
