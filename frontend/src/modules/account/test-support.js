// Test-only helpers for the identity pages. Imported by *.test.js files only; never by
// production code. The fake backend drives the real api-client through a stub `fetch`, so
// tests see the exact URLs, headers and bodies the pages send.
import { createApiClient } from '../../core/api-client.js';

/**
 * @typedef {object} FakeResponse
 * @property {number} [status]
 * @property {unknown} [body]
 * @property {Record<string, string>} [headers]
 */

/**
 * @typedef {object} RecordedCall
 * @property {string} method
 * @property {string} path pathname after `/api/v1`, without the query
 * @property {URLSearchParams} query
 * @property {string} url
 * @property {any} body parsed JSON body, or undefined
 * @property {Record<string, string>} headers
 */

/** @typedef {FakeResponse | ((call: RecordedCall) => FakeResponse)} Handler */

/**
 * @param {Record<string, Handler>} handlers keyed by `METHOD /path`, e.g. `GET /users/01H`
 */
export function fakeBackend(handlers) {
  /** @type {RecordedCall[]} */
  const calls = [];
  /** @type {any} */
  const fetch = async (/** @type {string} */ input, /** @type {RequestInit} */ init = {}) => {
    const url = new URL(input, 'http://localhost');
    const path = url.pathname.replace(/^\/api\/v1/, '');
    const method = (init.method ?? 'GET').toUpperCase();
    /** @type {RecordedCall} */
    const call = {
      method,
      path,
      query: url.searchParams,
      url: url.pathname + url.search,
      body: typeof init.body === 'string' ? JSON.parse(init.body) : undefined,
      headers: /** @type {Record<string, string>} */ (init.headers ?? {}),
    };
    calls.push(call);
    const handler = handlers[`${method} ${path}`];
    const response = typeof handler === 'function' ? handler(call) : handler;
    if (!response) {
      return new Response(JSON.stringify({ code: 'NOT_FOUND', title: 'Not found' }), {
        status: 404,
        headers: { 'Content-Type': 'application/problem+json' },
      });
    }
    const status = response.status ?? 200;
    const isProblem = status >= 400;
    const text = response.body === undefined ? '' : JSON.stringify(response.body);
    return new Response(status === 204 ? null : text, {
      status,
      headers: {
        'Content-Type': isProblem ? 'application/problem+json' : 'application/json',
        ...(response.headers ?? {}),
      },
    });
  };
  const api = createApiClient({ fetch });
  return { api, calls };
}

/**
 * @param {string} code
 * @param {string} title
 * @param {number} [status]
 * @param {Record<string, string[]>} [errors]
 * @returns {FakeResponse}
 */
export function problem(code, title, status = 422, errors) {
  return { status, body: { code, title, ...(errors ? { errors } : {}) } };
}

/**
 * @param {{ permissions?: string[], user?: Record<string, any> }} [options]
 */
export function fakeSession({ permissions = [], user = {} } = {}) {
  let current = { ...sampleUser(), ...user };
  return {
    can: (/** @type {string} */ code) => permissions.includes(code),
    user: () => current,
    load: async () => current,
    /** @param {Record<string, any>} next */
    setUser(next) {
      current = { ...current, ...next };
    },
  };
}

/** @param {Record<string, any>} [overrides] */
export function sampleUser(overrides = {}) {
  return {
    id: '01JDUSER0000000000000000A1',
    type: 'user',
    username: 'ana.cruz',
    display_name: 'Ana Cruz',
    email: 'ana@example.test',
    status: 'active',
    roles: [{ code: 'EMPLOYEE', name: 'Employee' }],
    mfa_enrolled: false,
    mfa_required: false,
    must_change_password: false,
    locked_until: null,
    last_login_at: '2026-11-29T01:02:03Z',
    employee_id: null,
    created_at: '2026-11-01T00:00:00Z',
    updated_at: '2026-11-29T01:02:03Z',
    ...overrides,
  };
}

/** The seeded roles (ADR 019), as `GET /roles` returns them. */
export const SAMPLE_ROLES = [
  ['SUPER_ADMIN', 'Super Admin', true, true],
  ['ADMIN', 'Administrator', true, true],
  ['HR', 'HR Officer', false, true],
  ['PAYROLL_OFFICER', 'Payroll Officer', false, true],
  ['PAYROLL_APPROVER', 'Payroll Approver', true, true],
  ['SUPERVISOR', 'Store Supervisor', false, false],
  ['CASHIER', 'Cashier', false, false],
  ['IT_ADMIN', 'IT Admin', true, true],
  ['AUDITOR', 'Auditor', true, true],
  ['EMPLOYEE', 'Employee', false, false],
  ['DPO', 'Data Protection Officer', true, true],
].map(([code, name, isPrivileged, requiresMfa]) => ({
  code,
  name,
  is_privileged: isPrivileged,
  requires_mfa: requiresMfa,
  permissions: [],
}));

/** Lets pending promises and microtasks run. */
export async function flush() {
  for (let i = 0; i < 10; i++) await new Promise((resolve) => setTimeout(resolve, 0));
}

/**
 * @param {HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement} control
 * @param {string} value
 */
export function typeInto(control, value) {
  control.value = value;
  control.dispatchEvent(new Event('input', { bubbles: true }));
  control.dispatchEvent(new Event('change', { bubbles: true }));
}

/** @param {HTMLInputElement} box @param {boolean} checked */
export function setChecked(box, checked) {
  box.checked = checked;
  box.dispatchEvent(new Event('input', { bubbles: true }));
  box.dispatchEvent(new Event('change', { bubbles: true }));
}

/** @param {HTMLFormElement} form */
export function submit(form) {
  form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
}

/**
 * The control whose label text contains `text`.
 * @param {ParentNode} root
 * @param {string} text
 * @returns {any}
 */
export function byLabel(root, text) {
  for (const label of root.querySelectorAll('label')) {
    if (!(label.textContent ?? '').includes(text)) continue;
    const id = label.getAttribute('for');
    if (id) return root.querySelector(`#${CSS.escape(id)}`);
    const inner = label.querySelector('input, select, textarea');
    if (inner) return inner;
  }
  return null;
}

/**
 * The button whose text contains `text`.
 * @param {ParentNode} root
 * @param {string} text
 * @returns {HTMLButtonElement | null}
 */
export function buttonNamed(root, text) {
  return /** @type {HTMLButtonElement | null} */ (
    Array.from(root.querySelectorAll('button')).find((b) => (b.textContent ?? '').trim().includes(text)) ?? null
  );
}
