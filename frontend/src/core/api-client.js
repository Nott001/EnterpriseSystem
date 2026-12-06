// @ts-check
/**
 * The only place in the app that calls `fetch` (01 §6). Implements the 02 API standard:
 * same-origin session cookie, `X-XSRF-TOKEN` on unsafe methods, `Idempotency-Key`,
 * `If-Match`/ETag, Problem Details → `ApiError`, and 401 / 419 / 429 handling.
 *
 * Spec 05: a 401 `REAUTH_REQUIRED` opens the step-up dialog (`onReauthRequired`) and retries
 * once; other 401s, `SESSION_EXPIRED` included, go to `onUnauthenticated`, except wrong
 * credentials or codes, which only the form that sent them handles.
 *
 * Spec 06: a 403 `PRIVACY_ACK_REQUIRED` (a new privacy notice was published) opens the
 * acknowledgment modal (`onPrivacyAckRequired`) and retries once (Review Focus 3).
 */
import { ApiError } from './errors.js';
import { newIdempotencyKey } from './idempotency.js';

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);
/** 401 codes that mean "that password or code was wrong", not "you are signed out". */
const CREDENTIAL_CODES = new Set(['AUTH_INVALID_CREDENTIALS', 'AUTH_MFA_INVALID', 'REAUTH_REQUIRED']);

/** Plain, user-safe fallback titles when a response carries no Problem Details body. */
/** @type {Record<number, string>} */
const FALLBACK_TITLES = {
  0: "We couldn't reach the server. Check your connection and try again.",
  401: 'Sign in to continue.',
  403: "You don't have permission to do that.",
  404: "We couldn't find what you were looking for.",
  409: 'This changed while you were working. Reload and try again.',
  412: 'Someone else changed this. Reload to see the latest version.',
  419: 'Your session expired. Try again.',
  423: 'This account is locked.',
  429: 'Too many requests. Wait a moment and try again.',
};
const GENERIC_TITLE = 'Something went wrong. Try again.';

/**
 * @typedef {object} RequestOptions
 * @property {unknown} [body] Sent as JSON; a `FormData` is sent as is (multipart uploads).
 * @property {string} [accept] `Accept` header; default `application/json`.
 * @property {boolean} [raw] Resolve with the raw `Response` in `response` instead of parsing JSON
 *   (file downloads). Errors are still thrown as `ApiError`.
 * @property {Record<string, unknown>} [query] Nested objects become `page[number]=2` style keys.
 * @property {boolean} [idempotent] Send an `Idempotency-Key` (kept across the internal retry).
 * @property {string} [idempotencyKey] Use this key instead of a new one (implies `idempotent`).
 * @property {string} [ifMatch] Sent as `If-Match`.
 * @property {AbortSignal} [signal]
 * @property {boolean} [skipAuthHandler] A 401 rejects without calling `onUnauthenticated`
 *   (e.g. `session.load()`, which treats 401 as "signed out").
 */

/**
 * @typedef {object} ApiResult
 * @property {number} status
 * @property {any} data `body.data`, or the whole body when it has no `data` key; null when empty.
 * @property {any} meta
 * @property {any} links
 * @property {string | null} etag `meta.etag`, else the `ETag` header without a `W/` prefix.
 * @property {Response} [response] The raw response, only for `raw` requests.
 */

/**
 * @typedef {object} ApiClient
 * @property {(method: string, path: string, opts?: RequestOptions) => Promise<ApiResult>} request
 * @property {(path: string, opts?: RequestOptions) => Promise<ApiResult>} get
 * @property {(path: string, body?: unknown, opts?: RequestOptions) => Promise<ApiResult>} post
 * @property {(path: string, body?: unknown, opts?: RequestOptions) => Promise<ApiResult>} put
 * @property {(path: string, body?: unknown, opts?: RequestOptions) => Promise<ApiResult>} patch
 * @property {(path: string, opts?: RequestOptions) => Promise<ApiResult>} del
 */

/**
 * @typedef {object} ApiClientOptions
 * @property {string} [baseUrl]
 * @property {typeof globalThis.fetch} [fetch]
 * @property {(error: ApiError) => void} [onUnauthenticated] Called on a 401 (for example
 *   `SESSION_EXPIRED`) before the promise rejects; not for wrong credentials or codes.
 * @property {() => Promise<boolean>} [onReauthRequired] Called on 401 `REAUTH_REQUIRED`; resolving
 *   true retries the request once with the same body and idempotency key.
 * @property {() => Promise<boolean>} [onPrivacyAckRequired] Called on 403 `PRIVACY_ACK_REQUIRED`;
 *   resolving true (the user acknowledged) retries the request once with the same body and key.
 * @property {() => void} [onResponse] Called whenever the server answered (anything but a 401);
 *   the app uses it to restart the idle timer.
 * @property {string} [csrfCookiePath] Default `/api/v1/auth/csrf` (ADR 004).
 */

/**
 * @param {URLSearchParams} params
 * @param {string} prefix
 * @param {unknown} value
 */
function appendQuery(params, prefix, value) {
  if (value === null || value === undefined) return;
  if (Array.isArray(value)) {
    params.append(prefix, value.join(','));
  } else if (typeof value === 'object') {
    for (const [key, inner] of Object.entries(value)) appendQuery(params, `${prefix}[${key}]`, inner);
  } else {
    params.append(prefix, String(value));
  }
}

/** @param {Record<string, unknown> | undefined} query */
function queryString(query) {
  if (!query) return '';
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) appendQuery(params, key, value);
  const text = params.toString();
  return text ? `?${text}` : '';
}

/** @returns {string | null} */
function xsrfToken() {
  if (typeof document === 'undefined') return null;
  for (const part of document.cookie.split(';')) {
    const [name, ...rest] = part.trim().split('=');
    if (name === 'XSRF-TOKEN') {
      const raw = rest.join('=');
      if (!raw) return null;
      try {
        return decodeURIComponent(raw);
      } catch {
        return raw;
      }
    }
  }
  return null;
}

/**
 * `Retry-After` as seconds: delta-seconds or an HTTP-date.
 * @param {string | null} header
 * @returns {number | null}
 */
function retryAfterSeconds(header) {
  if (!header) return null;
  const trimmed = header.trim();
  if (/^\d+$/.test(trimmed)) return Number(trimmed);
  const date = Date.parse(trimmed);
  if (Number.isNaN(date)) return null;
  return Math.max(0, Math.ceil((date - Date.now()) / 1000));
}

/** @param {unknown} error */
function isAbort(error) {
  return typeof error === 'object' && error !== null && /** @type {{ name?: unknown }} */ (error).name === 'AbortError';
}

/**
 * Reads the body as JSON. `undefined` means "no body"; a parse failure throws.
 * @param {Response} response
 */
async function readJson(response) {
  const text = await response.text();
  if (text.trim() === '') return undefined;
  return JSON.parse(text);
}

/** @param {unknown} value */
function isObject(value) {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/**
 * The server only issues strong tags, but a CDN that compresses the response (Cloudflare) rewrites the header to
 * `W/"…"`, which the server's strong If-Match comparison would reject with 412.
 * @param {string | null} header
 */
function strongTag(header) {
  return header ? header.replace(/^W\//, '') : null;
}

/**
 * @param {Response} response
 * @returns {Promise<ApiError>}
 */
async function toApiError(response) {
  const { status } = response;
  const contentType = response.headers.get('Content-Type') ?? '';
  /** @type {Record<string, any>} */
  let problem = {};
  if (/json/i.test(contentType)) {
    try {
      const body = await readJson(response);
      if (isObject(body)) problem = body;
    } catch {
      // A broken error body still becomes a generic ApiError below.
    }
  }
  const errors = isObject(problem.errors) ? problem.errors : {};
  return new ApiError({
    status,
    code: typeof problem.code === 'string' ? problem.code : `HTTP_${status}`,
    title: typeof problem.title === 'string' ? problem.title : (FALLBACK_TITLES[status] ?? GENERIC_TITLE),
    detail: typeof problem.detail === 'string' ? problem.detail : null,
    errors,
    traceId: typeof problem.trace_id === 'string' ? problem.trace_id : null,
    retryAfter: retryAfterSeconds(response.headers.get('Retry-After')),
    problems: problemItems(problem.problems),
    extensions: extensionMembers(problem),
  });
}

const STANDARD_MEMBERS = new Set([
  'type',
  'title',
  'status',
  'detail',
  'instance',
  'code',
  'errors',
  'problems',
  'trace_id',
]);

/**
 * The problem's non-standard members (e.g. `quote` with 409 PRICE_CHANGED).
 * @param {Record<string, unknown>} problem
 * @returns {Record<string, unknown>}
 */
function extensionMembers(problem) {
  return Object.fromEntries(Object.entries(problem).filter(([key]) => !STANDARD_MEMBERS.has(key)));
}

/**
 * Keeps well-formed `problems` entries (path and message strings) and drops anything else.
 * @param {unknown} value
 * @returns {import('./errors.js').ApiProblemItem[]}
 */
function problemItems(value) {
  if (!Array.isArray(value)) return [];
  return value
    .filter((p) => isObject(p) && typeof p.path === 'string' && typeof p.message === 'string')
    .map((p) => ({ path: p.path, message: p.message, ...(typeof p.code === 'string' ? { code: p.code } : {}) }));
}

function networkError() {
  return new ApiError({ status: 0, code: 'NETWORK_ERROR', title: FALLBACK_TITLES[0] });
}

/**
 * @param {ApiClientOptions} [options]
 * @returns {ApiClient}
 */
export function createApiClient({
  baseUrl = '/api/v1',
  fetch = globalThis.fetch,
  onUnauthenticated,
  onReauthRequired,
  onPrivacyAckRequired,
  onResponse,
  csrfCookiePath = '/api/v1/auth/csrf',
} = {}) {
  // Called as a plain function: browsers reject `fetch` invoked with a non-window `this`.
  const doFetch = fetch;

  /**
   * @param {string} url
   * @param {RequestInit} init
   */
  async function send(url, init) {
    try {
      return await doFetch(url, init);
    } catch (error) {
      if (isAbort(error)) throw error;
      throw networkError();
    }
  }

  /** @param {AbortSignal | undefined} signal */
  async function refreshCsrfCookie(signal) {
    await send(csrfCookiePath, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal,
    });
  }

  /** @type {ApiClient['request']} */
  async function request(method, path, opts = {}) {
    const verb = method.toUpperCase();
    const { body, query, ifMatch, signal, skipAuthHandler = false } = opts;
    const idempotencyKey = opts.idempotencyKey ?? (opts.idempotent ? newIdempotencyKey() : undefined);
    const url = `${baseUrl}${path}${queryString(query)}`;
    const isForm = typeof FormData !== 'undefined' && body instanceof FormData;

    const attempt = () => {
      /** @type {Record<string, string>} */
      const headers = { Accept: opts.accept ?? 'application/json' };
      if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json';
      if (!SAFE_METHODS.has(verb)) {
        const token = xsrfToken();
        if (token) headers['X-XSRF-TOKEN'] = token;
      }
      if (idempotencyKey) headers['Idempotency-Key'] = idempotencyKey;
      if (ifMatch) headers['If-Match'] = ifMatch;
      return send(url, {
        method: verb,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : isForm ? /** @type {FormData} */ (body) : JSON.stringify(body),
        signal,
      });
    };

    const attemptWithCsrf = async () => {
      let res = await attempt();
      if (res.status === 419) {
        // CSRF token expired: fetch a fresh XSRF-TOKEN cookie and retry once with the same key.
        await refreshCsrfCookie(signal);
        res = await attempt();
      }
      return res;
    };

    let response = await attemptWithCsrf();
    /** @type {ApiError | null} */
    let error = response.ok ? null : await toApiError(response);
    if (error?.status === 403 && error.code === 'PRIVACY_ACK_REQUIRED' && onPrivacyAckRequired) {
      // Acknowledge once, then retry exactly once; a second PRIVACY_ACK_REQUIRED is thrown.
      if (await onPrivacyAckRequired()) {
        response = await attemptWithCsrf();
        error = response.ok ? null : await toApiError(response);
      }
    }
    if (error?.status === 401 && error.code === 'REAUTH_REQUIRED' && onReauthRequired) {
      // Step-up (AUTH-07): once confirmed, retry exactly once; a second REAUTH_REQUIRED is thrown.
      if (await onReauthRequired()) {
        response = await attemptWithCsrf();
        error = response.ok ? null : await toApiError(response);
      }
    }
    if (response.status !== 401) onResponse?.();

    if (error) {
      if (error.status === 401 && !skipAuthHandler && !CREDENTIAL_CODES.has(error.code)) onUnauthenticated?.(error);
      throw error;
    }

    if (opts.raw) {
      return {
        status: response.status,
        data: null,
        meta: null,
        links: null,
        etag: strongTag(response.headers.get('ETag')),
        response,
      };
    }

    let parsed;
    try {
      parsed = response.status === 204 ? undefined : await readJson(response);
    } catch (error) {
      if (isAbort(error)) throw error;
      throw new ApiError({ status: response.status, code: 'INVALID_RESPONSE', title: GENERIC_TITLE });
    }
    const envelope = isObject(parsed) && 'data' in parsed;
    // The body's tag first: a CDN never rewrites it, while it may weaken the header (see strongTag).
    const metaEtag = envelope && isObject(parsed.meta) ? parsed.meta.etag : undefined;
    return {
      status: response.status,
      data: envelope ? parsed.data : (parsed ?? null),
      meta: envelope ? (parsed.meta ?? null) : null,
      links: envelope ? (parsed.links ?? null) : null,
      etag: typeof metaEtag === 'string' ? metaEtag : strongTag(response.headers.get('ETag')),
    };
  }

  return {
    request,
    get: (path, opts) => request('GET', path, opts),
    post: (path, body, opts) => request('POST', path, { ...opts, body }),
    put: (path, body, opts) => request('PUT', path, { ...opts, body }),
    patch: (path, body, opts) => request('PATCH', path, { ...opts, body }),
    del: (path, opts) => request('DELETE', path, opts),
  };
}
