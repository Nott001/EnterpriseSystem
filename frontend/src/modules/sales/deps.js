// @ts-check
/**
 * Services the POS register needs (spec 09). By default they come from the app context main.js sets up, the
 * session singleton and the browser; tests pass their own `getDeps` to `createRegisterPage`.
 */
import { session } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/**
 * @typedef {object} RegisterDeps
 * @property {ApiClient} api
 * @property {{ can: (code: string) => boolean, user: () => { id: string, display_name: string } | null }} session
 * @property {(path: string) => unknown} navigate
 * @property {Pick<Storage, 'getItem' | 'setItem' | 'removeItem'> | null} storage Where the cart survives a reload.
 * @property {() => boolean} online
 * @property {() => URLSearchParams} [search] The address bar query; tests pass their own.
 */

/** @typedef {() => RegisterDeps} GetRegisterDeps */

/** @type {GetRegisterDeps} */
export function registerDeps() {
  const { api, navigate } = getAppContext();
  return {
    api,
    session,
    navigate: (path) => navigate(path),
    storage: sessionStorageOrNull(),
    online: () => navigator.onLine,
    search: () => new URLSearchParams(window.location.search),
  };
}

/** @returns {RegisterDeps['storage']} sessionStorage, or null where the browser refuses it (private mode). */
function sessionStorageOrNull() {
  try {
    return window.sessionStorage;
  } catch {
    return null;
  }
}
