// @ts-check
/**
 * Services the payroll pages need (spec 10). By default they come from the app context main.js sets up plus the
 * session singleton. Tests pass their own `getDeps` to the page factories.
 */
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/**
 * @typedef {object} PayrollDeps
 * @property {ApiClient} api
 * @property {{ can: (code: string) => boolean, me?: () => any }} session `a|b` means either.
 * @property {(path: string) => unknown} [navigate]
 */

/** @typedef {() => PayrollDeps} GetPayrollDeps */

/** @type {GetPayrollDeps} */
export function payrollDeps() {
  const { api, navigate } = getAppContext();
  return { api, session, navigate: (path) => navigate(path) };
}

/** @param {PayrollDeps} deps @param {string} path */
export function goTo(deps, path) {
  if (deps.navigate) {
    void deps.navigate(path);
    return;
  }
  history.pushState(null, '', path);
  window.dispatchEvent(new PopStateEvent('popstate'));
}
