// @ts-check
/**
 * `/login` (spec 05 §3, design system section 12 with the ADR 023 changes). Username and
 * password, one generic error (AUTH-03), the lock message from `Retry-After`, "Forgot
 * password?" and the privacy-notice link. The login `status` picks the next step (ADR 018).
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { safeNext } from '../../core/router.js';
import {
  alertBox,
  authLayout,
  genericMessage,
  lockedMessage,
  passwordField,
  pathForStage,
  resolveDeps,
} from './layout.js';

/** @typedef {import('./layout.js').AuthDeps} AuthDeps */
/** @typedef {import('../../core/router.js').Page} Page */

export const INVALID_CREDENTIALS = 'Invalid username or password.';

/** @type {Record<string, string>} */
const STAGE_FOR_STATUS = {
  ok: 'complete',
  mfa_required: 'pending_mfa',
  password_change_required: 'password_change',
  mfa_enrollment_required: 'mfa_enrollment',
};

/** @type {Record<string, string>} */
const REASONS = {
  expired: 'Your session expired. Sign in again to continue.',
  'signed-out': 'You have signed out.',
  'password-reset': 'Your password has been changed. Sign in with your new password.',
};

/**
 * Sends the user on after `POST /auth/login` or `/auth/mfa/verify` answered `status`.
 * @param {AuthDeps} deps
 * @param {string} status
 * @param {string} next a safe path
 */
export async function continueAfterStatus(deps, status, next) {
  const stage = STAGE_FOR_STATUS[status] ?? 'complete';
  // A pending MFA login has no session user yet; every later stage does.
  if (stage !== 'pending_mfa') await deps.session.load();
  await deps.navigate(pathForStage(stage, next), { replace: true });
}

/**
 * @param {Partial<AuthDeps>} [overrides]
 * @returns {Page}
 */
export function createLoginPage(overrides) {
  return {
    title: 'Sign in',
    permission: null,
    render(container) {
      const deps = resolveDeps(overrides);
      const params = new URLSearchParams(location.search);
      const next = safeNext(params.get('next'));
      const reason = REASONS[params.get('reason') ?? ''] ?? null;

      const error = alertBox('danger');
      const notice = alertBox('info');
      if (reason) notice.show(reason);

      const form = html`<form class="auth__form" novalidate>
        <div class="field">
          <label class="field__label" for="login-username">Username</label>
          <span class="input-group">
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-user"></use></svg>
            <input
              class="input"
              id="login-username"
              name="username"
              type="text"
              autocomplete="username"
              autocapitalize="none"
              spellcheck="false"
              maxlength="64"
              required
            />
          </span>
        </div>
        ${passwordField({ name: 'password', label: 'Password', autocomplete: 'current-password' })}
        <div class="auth__row"><a class="auth__link" href="/forgot-password">Forgot password?</a></div>
        <button type="submit" class="btn btn--primary btn--lg btn--block">Sign in</button>
        <p class="auth__fine">
          See how we use your information in the <a class="auth__link" href="/privacy">privacy notice</a>.
        </p>
      </form>`;
      const formEl = /** @type {HTMLFormElement} */ (form.firstElementChild);
      formEl.prepend(error.element);
      formEl.prepend(notice.element);
      const username = /** @type {HTMLInputElement} */ (formEl.querySelector('[name="username"]'));
      const password = /** @type {HTMLInputElement} */ (formEl.querySelector('[name="password"]'));

      let busy = false;
      formEl.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        error.hide();
        const name = username.value.trim();
        if (name === '' || password.value === '') {
          error.show('Enter your username and password.');
          (name === '' ? username : password).focus();
          return;
        }
        busy = true;
        formEl.setAttribute('aria-busy', 'true');
        try {
          await deps.api.get('/auth/csrf', { skipAuthHandler: true }).catch(() => undefined);
          const result = await deps.api.post(
            '/auth/login',
            { username: name, password: password.value },
            { skipAuthHandler: true },
          );
          password.value = '';
          await continueAfterStatus(deps, String(result.data?.status ?? 'ok'), next);
        } catch (err) {
          password.value = '';
          if (err instanceof ApiError && err.status === 401) {
            error.show(INVALID_CREDENTIALS);
            username.focus();
          } else if (err instanceof ApiError && err.status === 423) {
            error.show(lockedMessage(err.retryAfter));
            username.focus();
          } else {
            error.show(genericMessage(err));
            username.focus();
          }
        } finally {
          busy = false;
          formEl.removeAttribute('aria-busy');
        }
      });

      container.replaceChildren(
        authLayout({ title: 'Welcome back', intro: 'Sign in to continue to your workspace.', body: form }),
      );
    },
    destroy() {},
  };
}

export default createLoginPage();
