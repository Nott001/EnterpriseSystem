// @ts-check
/**
 * Services the report pages need (spec 11). By default they come from the app context main.js sets up and the
 * session singleton; tests pass their own `getDeps` to the page factories.
 */
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/**
 * @typedef {object} ReportsDeps
 * @property {import('../../core/api-client.js').ApiClient} api
 * @property {{ can: (code: string) => boolean, me?: () => any }} session `a|b` means either.
 * @property {(path: string) => unknown} [navigate]
 * @property {() => string} [today] Today's Manila business date, YYYY-MM-DD (tests fix it).
 */

/** @typedef {() => ReportsDeps} GetReportsDeps */

/** @type {GetReportsDeps} */
export function reportsDeps() {
  const { api, navigate } = getAppContext();
  return { api, session, navigate: (path) => navigate(path) };
}

/** @param {ReportsDeps} deps @param {string} path */
export function goTo(deps, path) {
  if (deps.navigate) {
    void deps.navigate(path);
    return;
  }
  history.pushState(null, '', path);
  window.dispatchEvent(new PopStateEvent('popstate'));
}

/** Today in Asia/Manila (UTC+8, no daylight saving) as YYYY-MM-DD. @param {Date} [now] */
export function manilaToday(now = new Date()) {
  return new Date(now.getTime() + 8 * 3_600_000).toISOString().slice(0, 10);
}
