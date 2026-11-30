// @ts-check
/**
 * App-wide services for page modules that the router renders with only `(container, params)`:
 * the API client and `navigate`. main.js calls `setAppContext` once, before the router starts.
 * Tests pass their own doubles to the page factories instead.
 */

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/**
 * @typedef {object} AppContext
 * @property {ApiClient} api
 * @property {(path: string, options?: { replace?: boolean }) => Promise<unknown> | unknown} navigate
 */

/** @type {AppContext | null} */
let context = null;

/** @param {AppContext} value */
export function setAppContext(value) {
  context = value;
}

/** @returns {AppContext} */
export function getAppContext() {
  if (!context) throw new Error('setAppContext() has not been called');
  return context;
}

/** The app's API client. */
export function getApi() {
  return getAppContext().api;
}
