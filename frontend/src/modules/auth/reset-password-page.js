// @ts-check
/**
 * `/reset-password?token=…` (AUTH-06). The token is read once from the URL and removed from
 * the address bar (so it stays out of history and later Referer headers), then the user
 * chooses a new password. An invalid or used token offers a new link.
 */
import { ApiError } from '../../core/errors.js';
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import {
  PASSWORD_HINT,
  alertBox,
  authLayout,
  genericMessage,
  hasFieldErrors,
  passwordField,
  resolveDeps,
} from './layout.js';

/** @typedef {import('./layout.js').AuthDeps} AuthDeps */

export const TOKEN_INVALID = 'This reset link is invalid or has expired. Request a new one.';
const TOKEN_PATTERN = /^[A-Za-z0-9_-]{16,256}$/;

/**
 * @param {Partial<AuthDeps>} [overrides]
 * @returns {import('../../core/router.js').Page}
 */
export function createResetPasswordPage(overrides) {
  /** @type {import('../../core/forms.js').FormBinding | null} */
  let binding = null;
  return {
    title: 'Choose a new password',
    permission: null,
    render(container) {
      const deps = resolveDeps(overrides);
      const params = new URLSearchParams(location.search);
      const raw = params.get('token') ?? '';
      const token = TOKEN_PATTERN.test(raw) ? raw : '';
      if (params.has('token')) history.replaceState(history.state, '', location.pathname);

      const error = alertBox('danger');
      const newLink = html`<a class="btn btn--secondary btn--block" href="/forgot-password">Request a new link</a>`;
      const newLinkEl = /** @type {HTMLElement} */ (newLink.firstElementChild);
      newLinkEl.hidden = Boolean(token);

      const fragment = html`<div class="auth__body">
        <form class="auth__form" novalidate>
          ${passwordField({ name: 'password', label: 'New password', autocomplete: 'new-password', hint: PASSWORD_HINT })}
          ${passwordField({ name: 'password_confirmation', label: 'Confirm new password', autocomplete: 'new-password' })}
          <button type="submit" class="btn btn--primary btn--lg btn--block">Change password</button>
        </form>
        ${newLink}
        <a class="btn btn--ghost btn--block" href="/login">Back to sign in</a>
      </div>`;
      const body = /** @type {HTMLElement} */ (fragment.firstElementChild);
      const form = /** @type {HTMLFormElement} */ (body.querySelector('form'));
      body.prepend(error.element);

      const invalid = () => {
        form.hidden = true;
        newLinkEl.hidden = false;
        error.show(TOKEN_INVALID);
      };
      if (!token) invalid();

      binding = bindForm(form, {
        guard: false,
        onSubmit: async (values) => {
          error.hide();
          const password = String(values.password ?? '');
          if (password === '') {
            binding?.setErrors({ password: 'Enter a new password.' });
            return;
          }
          if (password !== String(values.password_confirmation ?? '')) {
            binding?.setErrors({ password_confirmation: "The passwords don't match." });
            return;
          }
          try {
            await deps.api.get('/auth/csrf', { skipAuthHandler: true }).catch(() => undefined);
            await deps.api.post('/auth/password/reset', { token, password }, { skipAuthHandler: true });
          } catch (err) {
            if (err instanceof ApiError && err.code === 'RESET_TOKEN_INVALID') {
              invalid();
              return;
            }
            if (hasFieldErrors(err, ['password'])) throw err;
            error.show(genericMessage(err));
            return;
          }
          form.reset();
          await deps.navigate('/login?reason=password-reset', { replace: true });
        },
      });

      container.replaceChildren(
        authLayout({
          title: 'Choose a new password',
          intro: 'Pick a password you have not used here before.',
          body: fragment,
        }),
      );
    },
    destroy() {
      binding?.destroy();
      binding = null;
    },
  };
}

export default createResetPasswordPage();
