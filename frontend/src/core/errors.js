// @ts-check
/**
 * Errors raised by the API client (02 §4). A Problem Details body maps onto `ApiError`;
 * transport failures use status 0 and code `NETWORK_ERROR`.
 */

/**
 * @typedef {object} ApiErrorInit
 * @property {number} status HTTP status, or 0 when the server could not be reached.
 * @property {string} code Stable machine code, e.g. `VALIDATION_FAILED`.
 * @property {string} title Short human summary, safe to show.
 * @property {string | null} [detail]
 * @property {Record<string, string[]>} [errors] Field errors keyed by request field name.
 * @property {string | null} [traceId] Server `trace_id`, for support.
 * @property {number | null} [retryAfter] Seconds to wait, from `Retry-After`.
 * @property {ApiProblemItem[]} [problems] Path-specific problems (spec 08 publish: `CATALOG_PUBLISH_INVALID`).
 */

/** @typedef {{ path: string, message: string, code?: string }} ApiProblemItem */

export class ApiError extends Error {
  /** @param {ApiErrorInit} init */
  constructor({ status, code, title, detail = null, errors = {}, traceId = null, retryAfter = null, problems = [] }) {
    super(detail || title);
    this.name = 'ApiError';
    /** @type {number} */
    this.status = status;
    /** @type {string} */
    this.code = code;
    /** @type {string} */
    this.title = title;
    /** @type {string | null} */
    this.detail = detail;
    /** @type {Record<string, string[]>} */
    this.errors = errors;
    /** @type {string | null} */
    this.traceId = traceId;
    /** @type {number | null} */
    this.retryAfter = retryAfter;
    /** @type {ApiProblemItem[]} */
    this.problems = problems;
  }
}
