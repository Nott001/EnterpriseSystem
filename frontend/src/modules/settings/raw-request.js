// @ts-check
/**
 * Requests that `core/api-client.js` cannot make yet (spec 06): a multipart upload (the company
 * logo) and a non-JSON download (the audit CSV export). It follows the same rules as the client:
 * same-origin cookie, `X-XSRF-TOKEN` on unsafe methods, one CSRF refresh on 419, one step-up and
 * retry on 401 `REAUTH_REQUIRED`, and Problem Details → `ApiError`. It resolves the raw
 * `Response` so the caller reads JSON or a Blob.
 *
 * TODO(lead): fold this into api-client (`body` FormData passthrough and `responseType: 'blob'`)
 * and delete this file.
 */
import { ApiError } from '../../core/errors.js';

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);
const GENERIC_TITLE = 'Something went wrong. Try again.';

/**
 * @typedef {object} RawOptions
 * @property {FormData | Record<string, unknown>} [body] FormData is sent as is; anything else as JSON.
 * @property {string} [accept] Default `application/json`.
 */

/** @typedef {(method: string, path: string, opts?: RawOptions) => Promise<Response>} RawRequest */

/** @returns {string | null} */
function xsrfToken() {
  for (const part of document.cookie.split(';')) {
    const [name, ...rest] = part.trim().split('=');
    if (name !== 'XSRF-TOKEN') continue;
    const value = rest.join('=');
    if (!value) return null;
    try {
      return decodeURIComponent(value);
    } catch {
      return value;
    }
  }
  return null;
}

/** @param {Response} response */
async function toApiError(response) {
  /** @type {Record<string, any>} */
  let problem = {};
  if (/json/i.test(response.headers.get('Content-Type') ?? '')) {
    try {
      const body = await response.json();
      if (body && typeof body === 'object' && !Array.isArray(body)) problem = body;
    } catch {
      // A broken error body still becomes a generic error.
    }
  }
  return new ApiError({
    status: response.status,
    code: typeof problem.code === 'string' ? problem.code : `HTTP_${response.status}`,
    title: typeof problem.title === 'string' ? problem.title : GENERIC_TITLE,
    detail: typeof problem.detail === 'string' ? problem.detail : null,
    errors: problem.errors && typeof problem.errors === 'object' ? problem.errors : {},
    traceId: typeof problem.trace_id === 'string' ? problem.trace_id : null,
  });
}

/**
 * @param {{ baseUrl?: string, fetch?: typeof globalThis.fetch, onReauthRequired?: () => Promise<boolean>, onResponse?: () => void, csrfCookiePath?: string }} [options]
 * @returns {RawRequest}
 */
export function createRawRequest({
  baseUrl = '/api/v1',
  fetch = globalThis.fetch,
  onReauthRequired,
  onResponse,
  csrfCookiePath = '/api/v1/auth/csrf',
} = {}) {
  const doFetch = fetch;

  /** @param {string} url @param {RequestInit} init */
  async function send(url, init) {
    try {
      return await doFetch(url, init);
    } catch (error) {
      if (error && typeof error === 'object' && /** @type {any} */ (error).name === 'AbortError') throw error;
      throw new ApiError({
        status: 0,
        code: 'NETWORK_ERROR',
        title: "We couldn't reach the server. Check your connection and try again.",
      });
    }
  }

  return async function rawRequest(method, path, { body, accept = 'application/json' } = {}) {
    const verb = method.toUpperCase();
    const attempt = () => {
      /** @type {Record<string, string>} */
      const headers = { Accept: accept };
      /** @type {BodyInit | undefined} */
      let payload;
      if (body instanceof FormData) payload = body;
      else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
      }
      if (!SAFE_METHODS.has(verb)) {
        const token = xsrfToken();
        if (token) headers['X-XSRF-TOKEN'] = token;
      }
      return send(`${baseUrl}${path}`, { method: verb, headers, credentials: 'same-origin', body: payload });
    };
    const attemptWithCsrf = async () => {
      let response = await attempt();
      if (response.status === 419) {
        await send(csrfCookiePath, {
          method: 'GET',
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
        });
        response = await attempt();
      }
      return response;
    };

    let response = await attemptWithCsrf();
    if (!response.ok) {
      const error = await toApiError(response);
      if (
        error.status !== 401 ||
        error.code !== 'REAUTH_REQUIRED' ||
        !onReauthRequired ||
        !(await onReauthRequired())
      ) {
        if (response.status !== 401) onResponse?.();
        throw error;
      }
      response = await attemptWithCsrf();
    }
    if (response.status !== 401) onResponse?.();
    if (response.ok) return response;
    throw await toApiError(response);
  };
}
