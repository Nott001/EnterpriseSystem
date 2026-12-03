// @ts-check
/**
 * Shared pieces of the sign-in pages: the design-system `/login` layout with the ADR 023
 * changes (no PIN tab, no "Remember me", no attempts-left message, no business figures),
 * password inputs with a show/hide button, the error alert, and the page dependencies.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { session as appSession } from '../../core/session.js';
import { getAppContext } from './context.js';

/**
 * What a sign-in page needs. Tests pass doubles; the app uses the context and the session singleton.
 * @typedef {object} AuthDeps
 * @property {import('../../core/api-client.js').ApiClient} api
 * @property {Pick<import('../../core/session.js').Session, 'load' | 'logout' | 'stage' | 'isAuthenticated' | 'user'>} session
 * @property {(path: string, options?: { replace?: boolean }) => unknown} navigate
 */

/**
 * @param {Partial<AuthDeps>} [overrides]
 * @returns {AuthDeps}
 */
export function resolveDeps(overrides = {}) {
  if (overrides.api && overrides.session && overrides.navigate) return /** @type {AuthDeps} */ (overrides);
  const context = getAppContext();
  return {
    api: overrides.api ?? context.api,
    session: overrides.session ?? appSession,
    navigate: overrides.navigate ?? context.navigate,
  };
}

/** AUTH-02 policy hint (ADR 023 item 6). */
export const PASSWORD_HINT =
  'Use 12 to 128 characters. Any characters are allowed, including spaces; there are no rules about symbols or numbers. Avoid common passwords and your name or username.';

export const ICON_ALERT = 'i-alert';

/** @param {string} id */
function icon(id) {
  return html`<svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#${id}"></use></svg>`;
}

/**
 * The `/login` layout: a brand panel (from 1100px) and the form card, which shows the logo itself below 1100px.
 * @param {{ title: string, intro?: string | null, body: Node }} options
 * @returns {DocumentFragment}
 */
export function authLayout({ title, intro = null, body }) {
  const appName = import.meta.env.VITE_APP_NAME || 'OmniProduct';
  return html`<div class="auth">
    <div class="auth__brand">
      <p class="auth__brand-name">
        <span class="brand-logo brand-logo--lg" aria-hidden="true"></span
        ><span class="visually-hidden">${appName}</span>
      </p>
      <p class="auth__tagline">Sell, schedule and pay your team from one place.</p>
      <p class="auth__lede">
        POS, employee records and payroll share one account. Sign in with the username your administrator gave you.
      </p>
    </div>
    <div class="auth__panel">
      <div class="auth__card">
        <p class="auth__card-logo">
          <span class="brand-logo brand-logo--lg" aria-hidden="true"></span
          ><span class="visually-hidden">${appName}</span>
        </p>
        <h1 class="auth__title">${title}</h1>
        ${intro ? html`<p class="auth__intro">${intro}</p>` : null} ${body}
        <p class="auth__help">Trouble signing in? Contact your store administrator.</p>
      </div>
    </div>
  </div>`;
}

/**
 * A hidden danger alert whose text is announced when it changes (`role="alert"`).
 * @param {string} [kind] `danger` | `info` | `success` | `warning`
 */
export function alertBox(kind = 'danger') {
  const iconId = kind === 'danger' || kind === 'warning' ? 'i-alert' : kind === 'success' ? 'i-check-circle' : 'i-info';
  const fragment = html`<div class="${`alert alert--${kind}`}" role="${kind === 'danger' ? 'alert' : 'status'}" hidden>
    ${icon(iconId)}
    <div class="alert__text"></div>
  </div>`;
  const box = /** @type {HTMLElement} */ (fragment.firstElementChild);
  const text = /** @type {HTMLElement} */ (box.querySelector('.alert__text'));
  return {
    element: box,
    /** @param {string | Node} message */
    show(message) {
      text.replaceChildren(typeof message === 'string' ? document.createTextNode(message) : message);
      box.hidden = false;
    },
    hide() {
      text.replaceChildren();
      box.hidden = true;
    },
  };
}

let fieldCount = 0;

/**
 * A labelled password input with a show/hide button (design system `.input-action`).
 * @param {{ name: string, label: string, autocomplete: 'current-password' | 'new-password', hint?: string, required?: boolean }} options
 * @returns {DocumentFragment}
 */
export function passwordField({ name, label, autocomplete, hint, required = true }) {
  const id = `auth-${name}-${++fieldCount}`;
  const hintId = `${id}-hint`;
  const fragment = html`<div class="field">
    <label class="field__label" for="${id}">${label}</label>
    <span class="input-group">
      ${icon('i-lock')}
      <input
        class="input has-action"
        id="${id}"
        name="${name}"
        type="password"
        autocomplete="${autocomplete}"
        maxlength="1024"
        aria-describedby="${hint ? hintId : ''}"
      />
      <button type="button" class="input-action" aria-label="Show password" aria-pressed="false" aria-controls="${id}">
        ${icon('i-eye')}
      </button>
    </span>
    ${hint ? html`<span class="field__hint" id="${hintId}">${hint}</span>` : null}
  </div>`;
  const input = /** @type {HTMLInputElement} */ (fragment.querySelector('input'));
  if (!hint) input.removeAttribute('aria-describedby');
  input.required = required;
  const toggle = /** @type {HTMLButtonElement} */ (fragment.querySelector('.input-action'));
  toggle.addEventListener('click', () => {
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(show));
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
  return fragment;
}

/**
 * Lock message from `Retry-After` (AUTH-03/04): "Try again in N minutes."
 * @param {number | null} retryAfterSeconds
 */
export function lockedMessage(retryAfterSeconds) {
  const minutes = Math.max(1, Math.ceil((retryAfterSeconds ?? 60) / 60));
  return `Your account is locked. Try again in ${minutes} ${minutes === 1 ? 'minute' : 'minutes'}.`;
}

/**
 * A plain, safe message for an error a sign-in form could not map to a field.
 * @param {unknown} error
 */
export function genericMessage(error) {
  if (!(error instanceof ApiError)) return 'Something went wrong. Try again.';
  if (error.status === 423) return lockedMessage(error.retryAfter);
  if (error.status === 429) return 'Too many attempts. Wait a moment and try again.';
  return error.title;
}

/**
 * True when the error carries field errors for at least one of `fields` (so `bindForm` can show them).
 * @param {unknown} error
 * @param {string[]} fields
 */
export function hasFieldErrors(error, fields) {
  return error instanceof ApiError && Object.keys(error.errors).some((key) => fields.includes(key));
}

/**
 * Where a step page sends the user next: the step for the current stage, or `next`.
 * @param {string | null} stage
 * @param {string} next a safe path
 */
export function pathForStage(stage, next) {
  const query = next !== '/' ? `?next=${encodeURIComponent(next)}` : '';
  if (stage === 'pending_mfa') return `/login/mfa${query}`;
  if (stage === 'password_change') return `/login/change-password${query}`;
  if (stage === 'mfa_enrollment') return `/login/enroll-mfa${query}`;
  return next;
}

/**
 * A "Sign out" button for the forced steps, so a user can start again.
 * @param {AuthDeps} deps
 */
export function signOutButton(deps) {
  const fragment = html`<button type="button" class="btn btn--ghost btn--block">Sign out</button>`;
  const button = /** @type {HTMLButtonElement} */ (fragment.firstElementChild);
  button.addEventListener('click', async () => {
    button.disabled = true;
    await deps.session.logout();
    await deps.navigate('/login');
  });
  return button;
}
