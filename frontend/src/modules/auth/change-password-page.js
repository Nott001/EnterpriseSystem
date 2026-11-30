// @ts-check
/**
 * `/login/change-password`: the forced password change (ADR 018 step 2). Current and new
 * password with the AUTH-02 hint; policy errors from the server map onto the fields.
 */
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import { safeNext } from '../../core/router.js';
import {
  PASSWORD_HINT,
  alertBox,
  authLayout,
  genericMessage,
  hasFieldErrors,
  passwordField,
  pathForStage,
  resolveDeps,
  signOutButton,
} from './layout.js';

/** @typedef {import('./layout.js').AuthDeps} AuthDeps */

/**
 * @param {Partial<AuthDeps>} [overrides]
 * @returns {import('../../core/router.js').Page}
 */
export function createChangePasswordPage(overrides) {
  /** @type {import('../../core/forms.js').FormBinding | null} */
  let binding = null;
  return {
    title: 'Change your password',
    permission: null,
    render(container) {
      const deps = resolveDeps(overrides);
      const next = safeNext(new URLSearchParams(location.search).get('next'));
      const error = alertBox('danger');
      const fragment = html`<form class="auth__form" novalidate>
        ${passwordField({ name: 'current_password', label: 'Current password', autocomplete: 'current-password' })}
        ${passwordField({ name: 'password', label: 'New password', autocomplete: 'new-password', hint: PASSWORD_HINT })}
        ${passwordField({ name: 'password_confirmation', label: 'Confirm new password', autocomplete: 'new-password' })}
        <button type="submit" class="btn btn--primary btn--lg btn--block">Change password</button>
      </form>`;
      const form = /** @type {HTMLFormElement} */ (fragment.firstElementChild);
      form.prepend(error.element);
      form.append(signOutButton(deps));

      binding = bindForm(form, {
        guard: false,
        onSubmit: async (values) => {
          error.hide();
          const current = String(values.current_password ?? '');
          const password = String(values.password ?? '');
          const confirmation = String(values.password_confirmation ?? '');
          /** @type {Record<string, string>} */
          const missing = {};
          if (current === '') missing.current_password = 'Enter your current password.';
          if (password === '') missing.password = 'Enter a new password.';
          else if (password !== confirmation) missing.password_confirmation = "The passwords don't match.";
          if (Object.keys(missing).length) {
            binding?.setErrors(missing);
            return;
          }
          try {
            await deps.api.post('/me/password', { current_password: current, password });
          } catch (err) {
            if (hasFieldErrors(err, ['current_password', 'password'])) throw err;
            error.show(genericMessage(err));
            error.element.focus();
            return;
          }
          form.reset();
          await deps.session.load();
          await deps.navigate(pathForStage(deps.session.stage(), next), { replace: true });
        },
      });
      error.element.tabIndex = -1;

      container.replaceChildren(
        authLayout({
          title: 'Change your password',
          intro: 'Your administrator asked you to choose a new password before you continue.',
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

export default createChangePasswordPage();
