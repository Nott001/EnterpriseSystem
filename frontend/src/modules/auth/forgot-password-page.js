// @ts-check
/**
 * `/forgot-password` (AUTH-06): asks for the email address. The answer is always the same
 * confirmation, whether or not an account matches, so the page reveals nothing. Only a
 * network failure, rate limiting or a server error asks the user to try again.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { alertBox, authLayout, genericMessage, resolveDeps } from './layout.js';

/** @typedef {import('./layout.js').AuthDeps} AuthDeps */

export const FORGOT_CONFIRMATION =
  "If an account uses that email address, we've sent it a link to reset the password. Check your inbox and spam folder. The link works once and expires soon.";

/** @param {unknown} error */
function mustRetry(error) {
  return !(error instanceof ApiError) || error.status === 0 || error.status === 429 || error.status >= 500;
}

/**
 * @param {Partial<AuthDeps>} [overrides]
 * @returns {import('../../core/router.js').Page}
 */
export function createForgotPasswordPage(overrides) {
  return {
    title: 'Reset your password',
    permission: null,
    render(container) {
      const deps = resolveDeps(overrides);
      const error = alertBox('danger');
      const fragment = html`<div class="auth__body">
        <form class="auth__form" novalidate>
          <div class="field">
            <label class="field__label" for="forgot-email">Email address</label>
            <input
              class="input"
              id="forgot-email"
              name="email"
              type="email"
              inputmode="email"
              autocomplete="email"
              autocapitalize="none"
              spellcheck="false"
              maxlength="254"
              required
            />
          </div>
          <button type="submit" class="btn btn--primary btn--lg btn--block">Send reset link</button>
        </form>
        <div class="auth__done" data-forgot-done hidden>
          <div class="alert alert--success" role="status">
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-check-circle"></use></svg>
            <div data-forgot-message></div>
          </div>
        </div>
        <a class="btn btn--ghost btn--block" href="/login">Back to sign in</a>
      </div>`;
      const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));
      form.prepend(error.element);
      const email = /** @type {HTMLInputElement} */ (form.querySelector('[name="email"]'));
      const done = /** @type {HTMLElement} */ (fragment.querySelector('[data-forgot-done]'));
      const message = /** @type {HTMLElement} */ (fragment.querySelector('[data-forgot-message]'));

      const confirm = () => {
        form.hidden = true;
        done.hidden = false;
        message.textContent = FORGOT_CONFIRMATION;
        message.tabIndex = -1;
        message.focus();
      };

      let busy = false;
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        error.hide();
        const value = email.value.trim();
        if (value === '' || !value.includes('@')) {
          error.show('Enter your email address, for example name@example.com.');
          email.setAttribute('aria-invalid', 'true');
          email.focus();
          return;
        }
        email.removeAttribute('aria-invalid');
        busy = true;
        form.setAttribute('aria-busy', 'true');
        try {
          await deps.api.get('/auth/csrf', { skipAuthHandler: true }).catch(() => undefined);
          await deps.api.post('/auth/password/forgot', { email: value }, { skipAuthHandler: true });
          confirm();
        } catch (err) {
          if (mustRetry(err)) {
            error.show(genericMessage(err));
            email.focus();
          } else {
            confirm();
          }
        } finally {
          busy = false;
          form.removeAttribute('aria-busy');
        }
      });

      container.replaceChildren(
        authLayout({
          title: 'Reset your password',
          intro: "Enter the email address on your account and we'll send you a link to choose a new password.",
          body: fragment,
        }),
      );
    },
    destroy() {},
  };
}

export default createForgotPasswordPage();
