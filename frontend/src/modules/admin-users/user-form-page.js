// @ts-check
/**
 * /admin/users/new — create a user account (spec 05 §3, ADR 024).
 *
 * - "Send a reset link" is the default initial password; "Show a one-time password" is the
 *   only choice while the email is empty. A generated password is shown once in a modal.
 * - Privileged roles need `users.grant_privileged` and reveal a required reason.
 * - With `employees.read_directory`, an employee picker links the account (spec 07); a profile's
 *   "Create user account" link prefills it with `?employee=<id>`.
 */
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import { goTo, identityDeps } from '../account/deps.js';
import { errorText, formAlert, isFieldError, showAlert, showSecrets, withFieldErrors } from '../account/shared.js';
import { createEmployeePicker } from './employee-picker.js';
import { createRoleChooser } from './role-chooser.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('../account/deps.js').GetDeps} GetDeps */
/** @typedef {import('./role-chooser.js').RoleInfo} RoleInfo */

/** Coded 422s that name no field, mapped to the field that shows them. */
export const CREATE_ERROR_FIELDS = {
  USERNAME_TAKEN: 'username',
  EMAIL_TAKEN: 'email',
  EMPLOYEE_NOT_FOUND: 'employee_id',
  EMPLOYEE_ALREADY_LINKED: 'employee_id',
  ROLE_GRANT_FORBIDDEN: 'roles',
  SUPER_ADMIN_LIMIT: 'roles',
};

const USERNAME_HINT = '3 to 32 characters: lowercase letters, numbers, dots, underscores or hyphens.';

/**
 * @param {GetDeps} [getDeps]
 * @returns {Page}
 */
export function createUserFormPage(getDeps = identityDeps) {
  /** @type {import('../../core/forms.js').FormBinding | null} */
  let binding = null;

  return {
    title: 'Create user',
    permission: 'users.manage',
    async render(container) {
      const deps = getDeps();
      /** @type {RoleInfo[]} */
      let roles = [];
      let loadError = '';
      try {
        const result = await deps.api.get('/roles');
        roles = Array.isArray(result.data) ? result.data : [];
      } catch (error) {
        loadError = errorText(error);
      }

      const chooser = createRoleChooser({
        roles,
        canGrantPrivileged: deps.session.can('users.grant_privileged'),
        mode: 'create',
      });

      const fragment = html`<div class="page-head">
          <h1 class="page-head__title">Create user</h1>
          <div class="page-head__actions"><a class="btn btn--neutral" href="/admin/users">Back to users</a></div>
        </div>
        <div class="card">
          <div class="card__body">
            <form class="stack form-narrow" data-form="create" novalidate>
              ${formAlert()}
              <div class="form-grid">
                <app-form-field label="Username" hint="${USERNAME_HINT}" required>
                  <input
                    class="input"
                    name="username"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    maxlength="32"
                  />
                </app-form-field>
                <app-form-field label="Display name" required>
                  <input class="input" name="display_name" autocomplete="off" maxlength="120" />
                </app-form-field>
                <app-form-field class="span-2" label="Email" hint="Used for the password reset link and notifications.">
                  <input class="input" type="email" name="email" autocomplete="off" maxlength="254" />
                </app-form-field>
              </div>
              <div data-employee></div>
              <div data-roles></div>
              <div class="form-grid">
                <app-form-field label="Status">
                  <select class="select" name="status">
                    <option value="active">Active</option>
                    <option value="disabled">Disabled</option>
                  </select>
                </app-form-field>
                <div class="field">
                  <label class="check">
                    <input type="checkbox" name="must_change_password" checked />
                    <span>Must change password at first sign-in</span>
                  </label>
                </div>
              </div>
              <fieldset class="field choice-group">
                <legend class="field__label">Initial password</legend>
                <label class="radio">
                  <input type="radio" name="initial_password" value="reset_link" checked />
                  <span>Send a reset link (recommended)</span>
                </label>
                <label class="radio">
                  <input type="radio" name="initial_password" value="generated" />
                  <span>Show a one-time password</span>
                </label>
                <p class="field__hint" id="create-user-no-email" data-no-email hidden>
                  Accounts without an email can only use a one-time password.
                </p>
              </fieldset>
              <div class="btn-row">
                <button type="submit" class="btn btn--primary">Create user</button>
                <a class="btn btn--ghost" href="/admin/users">Cancel</a>
              </div>
            </form>
          </div>
        </div>`;

      /** @type {HTMLElement} */ (fragment.querySelector('[data-roles]')).replaceWith(chooser.fragment);
      const picker = deps.session.can('employees.read_directory')
        ? createEmployeePicker({
            api: deps.api,
            can: (code) => deps.session.can(code),
            preselect: new URLSearchParams(location.search).get('employee'),
          })
        : null;
      const employeeSlot = /** @type {HTMLElement} */ (fragment.querySelector('[data-employee]'));
      if (picker) employeeSlot.replaceWith(picker.fragment);
      else employeeSlot.remove();
      const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));
      const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
      const email = /** @type {HTMLInputElement} */ (form.querySelector('input[name="email"]'));
      const resetLink = /** @type {HTMLInputElement} */ (form.querySelector('input[value="reset_link"]'));
      const generated = /** @type {HTMLInputElement} */ (form.querySelector('input[value="generated"]'));
      const noEmailHint = /** @type {HTMLElement} */ (form.querySelector('[data-no-email]'));

      let forced = false;
      const syncInitialPassword = () => {
        const empty = email.value.trim() === '';
        noEmailHint.hidden = !empty;
        resetLink.disabled = empty;
        if (empty) {
          if (!generated.checked) forced = true;
          generated.checked = true;
          resetLink.setAttribute('aria-describedby', noEmailHint.id);
        } else {
          resetLink.removeAttribute('aria-describedby');
          if (forced) resetLink.checked = true;
          forced = false;
        }
      };
      email.addEventListener('input', syncInitialPassword);
      syncInitialPassword();

      await picker?.ready();
      container.replaceChildren(fragment);
      if (loadError) showAlert(alert, loadError);

      binding = bindForm(form, {
        onSubmit: async () => {
          showAlert(alert, '');
          const username = /** @type {HTMLInputElement} */ (form.elements.namedItem('username')).value
            .trim()
            .toLowerCase();
          const displayName = /** @type {HTMLInputElement} */ (form.elements.namedItem('display_name')).value.trim();
          const emailValue = email.value.trim();
          const reason = chooser.reason();

          /** @type {Record<string, string>} */
          const missing = {};
          if (!username) missing.username = 'Enter a username.';
          if (!displayName) missing.display_name = 'Enter a display name.';
          if (reason !== undefined && !reason) missing.reason = 'Enter a reason for the privileged roles.';
          const linkReason = picker?.reason() ?? null;
          if (linkReason === '') missing.link_reason = 'Enter a reason for linking this account to an employee.';
          if (Object.keys(missing).length) {
            binding?.setErrors(missing);
            return;
          }

          /** @type {Record<string, unknown>} */
          const body = {
            username,
            display_name: displayName,
            ...(emailValue ? { email: emailValue } : {}),
            roles: chooser.selected(),
            status: /** @type {HTMLSelectElement} */ (form.elements.namedItem('status')).value,
            must_change_password: /** @type {HTMLInputElement} */ (form.elements.namedItem('must_change_password'))
              .checked,
            initial_password: emailValue && resetLink.checked ? 'reset_link' : 'generated',
            ...(reason || linkReason ? { reason: [reason, linkReason].filter(Boolean).join(' · ') } : {}),
            ...(picker?.value() ? { employee_id: picker.value() } : {}),
          };

          let result;
          try {
            result = await deps.api.post('/users', body);
          } catch (error) {
            const mapped = withFieldErrors(error, CREATE_ERROR_FIELDS);
            if (isFieldError(mapped)) throw mapped;
            showAlert(alert, errorText(error));
            return;
          }

          binding?.markClean();
          const id = String(result.data?.id ?? '');
          const oneTime = result.meta?.one_time_password;
          if (typeof oneTime === 'string' && oneTime) {
            await showSecrets({
              heading: 'One-time password',
              intro: `Give this password to ${displayName} in person. They must change it when they first sign in.`,
              secrets: [oneTime],
            });
          } else {
            toast.show({
              message: `User created. A link to set a password was sent to ${emailValue}.`,
              tone: 'success',
            });
          }
          goTo(deps, `/admin/users/${encodeURIComponent(id)}`);
        },
      });
    },
    destroy() {
      binding?.destroy();
      binding = null;
    },
  };
}

export default createUserFormPage();
