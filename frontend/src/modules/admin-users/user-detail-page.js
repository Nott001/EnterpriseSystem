// @ts-check
/**
 * /admin/users/:id — one user account (spec 05 §3).
 *
 * - Details card for everyone with `users.read`.
 * - With `users.manage`: edit name and email (`If-Match`), the roles editor (step-up and a
 *   reason for privileged changes) and the account actions, each confirmed first. Your own
 *   roles and status are not offered (AC-05).
 * - The extension area renders `extensions` generically (spec 08 fills it).
 * - ADR 041: with `users.manage` and `employees.read_directory`, a "Linked employee" card links the account to an
 *   employee or removes the link (with a reason); "Reset with a one-time password" shows a new password once; with
 *   `users.view_as`, "View as" opens the app as this user (ADR 040 item 6).
 */
import { extensionRenderer } from './extension-renderers.js';
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import { confirm } from '../../components/app-confirm.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import { identityDeps } from '../account/deps.js';
import {
  askReason,
  errorText,
  formAlert,
  formatDateTime,
  isFieldError,
  mfaTag,
  roleTags,
  showAlert,
  showSecrets,
  statusTag,
  withFieldErrors,
} from '../account/shared.js';
import { startViewAs } from '../view-as/view-as.js';
import { createEmployeePicker } from './employee-picker.js';
import { createRoleChooser } from './role-chooser.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('../account/deps.js').GetDeps} GetDeps */
/** @typedef {import('../account/deps.js').IdentityDeps} IdentityDeps */
/** @typedef {import('../../core/forms.js').FormBinding} FormBinding */
/** @typedef {import('./role-chooser.js').RoleInfo} RoleInfo */

export const STALE_MESSAGE = 'This user was changed by someone else. Reload to see the latest.';

/**
 * @typedef {object} UserAction
 * @property {string} path endpoint suffix, e.g. `disable`
 * @property {string} label button text
 * @property {string} title dialog title
 * @property {string} body dialog text
 * @property {string} confirmLabel
 * @property {string} done toast after success
 * @property {boolean} [reason] asks for a required reason
 * @property {boolean} [danger]
 * @property {(user: any) => boolean} when shown when true
 */

/** @type {UserAction[]} */
const ACTIONS = [
  {
    path: 'disable',
    label: 'Disable',
    title: 'Disable this account?',
    body: 'The user is signed out everywhere and cannot sign in until the account is enabled again.',
    confirmLabel: 'Disable account',
    done: 'Account disabled.',
    reason: true,
    danger: true,
    when: (u) => u.status === 'active',
  },
  {
    path: 'enable',
    label: 'Enable',
    title: 'Enable this account?',
    body: 'The user can sign in again.',
    confirmLabel: 'Enable account',
    done: 'Account enabled.',
    when: (u) => u.status !== 'active',
  },
  {
    path: 'unlock',
    label: 'Unlock',
    title: 'Unlock this account?',
    body: 'The failed sign-in count is cleared and the user can try again now.',
    confirmLabel: 'Unlock account',
    done: 'Account unlocked.',
    when: (u) => Boolean(u.locked_until),
  },
  {
    path: 'reset-mfa',
    label: 'Reset MFA',
    title: 'Reset two-step verification?',
    body: 'The authenticator and recovery codes are removed. The user sets up two-step verification again.',
    confirmLabel: 'Reset two-step verification',
    done: 'Two-step verification reset.',
    reason: true,
    danger: true,
    when: (u) => Boolean(u.mfa_enrolled),
  },
  {
    path: 'force-password-reset',
    label: 'Force password reset',
    title: 'Force a password reset?',
    body: 'The user must choose a new password at the next sign-in, and a reset link is emailed if they have an email.',
    confirmLabel: 'Force password reset',
    done: 'The user must change their password at the next sign-in.',
    when: () => true,
  },
  {
    path: 'one-time-password',
    label: 'Reset with a one-time password',
    title: 'Reset with a one-time password?',
    body: 'A new password is shown to you once. Give it to the user in person; they must change it when they sign in. They are signed out everywhere.',
    confirmLabel: 'Reset password',
    done: 'Password reset. The user must change it at the next sign-in.',
    when: () => true,
  },
  {
    path: 'revoke-sessions',
    label: 'Sign out everywhere',
    title: 'Sign out everywhere?',
    body: 'Every session of this user ends. They must sign in again.',
    confirmLabel: 'Sign out everywhere',
    done: 'All sessions of this user were signed out.',
    when: () => true,
  },
];

/**
 * @param {GetDeps} [getDeps]
 * @returns {Page}
 */
export function createUserDetailPage(getDeps = identityDeps) {
  /** @type {FormBinding[]} */
  let bindings = [];

  return {
    title: 'User',
    permission: 'users.read',
    async render(container, params) {
      const deps = getDeps();
      const id = params.id ?? '';
      const path = `/users/${encodeURIComponent(id)}`;
      const canManage = deps.session.can('users.manage');

      /** @type {any} */
      let user;
      /** @type {string | null} */
      let etag;
      /** @type {RoleInfo[]} */
      let roles = [];
      try {
        const [result, roleResult] = await Promise.all([
          deps.api.get(path),
          canManage ? deps.api.get('/roles').catch(() => null) : Promise.resolve(null),
        ]);
        user = result.data;
        etag = result.etag;
        roles = Array.isArray(roleResult?.data) ? roleResult.data : [];
      } catch (error) {
        const notFound = error instanceof ApiError && error.status === 404;
        container.replaceChildren(
          html`<div class="page-head">
              <h1 class="page-head__title">${notFound ? 'User not found' : 'User'}</h1>
            </div>
            <p class="alert alert--danger" role="alert">
              ${notFound ? 'This user does not exist or was removed.' : errorText(error)}
            </p>
            <p><a class="btn btn--neutral" href="/admin/users">Back to users</a></p>`,
        );
        return;
      }

      const self = deps.session.user()?.id === user.id;

      const fragment = html`<div class="page-head">
          <div class="page-head__text">
            <h1 class="page-head__title" data-title></h1>
            <p class="page-head__sub num" data-username></p>
          </div>
          <div class="page-head__actions">
            <button type="button" class="btn btn--neutral" data-view-as hidden>
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-eye"></use></svg>
              <span>View as</span>
            </button>
            <a class="btn btn--neutral" href="/admin/users">Back to users</a>
          </div>
        </div>
        <div class="detail-grid">
          <section class="card" aria-labelledby="user-details-title">
            <div class="card__head"><h2 class="card__title" id="user-details-title">Details</h2></div>
            <div class="card__body" data-details></div>
          </section>
          <div data-profile-slot></div>
          <div data-employee-slot></div>
          <div data-roles-slot></div>
          <div data-actions-slot></div>
          <div data-extensions class="stack"></div>
        </div>`;

      const titleEl = /** @type {HTMLElement} */ (fragment.querySelector('[data-title]'));
      const usernameEl = /** @type {HTMLElement} */ (fragment.querySelector('[data-username]'));
      const detailsEl = /** @type {HTMLElement} */ (fragment.querySelector('[data-details]'));
      const rolesSlot = /** @type {HTMLElement} */ (fragment.querySelector('[data-roles-slot]'));
      const actionsSlot = /** @type {HTMLElement} */ (fragment.querySelector('[data-actions-slot]'));
      const employeeSlot = /** @type {HTMLElement} */ (fragment.querySelector('[data-employee-slot]'));

      // ----- View as (ADR 040 item 6); the server refuses privileged accounts -----
      const viewAs = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-view-as]'));
      if (deps.session.can('users.view_as') && !self && user.status === 'active') {
        viewAs.hidden = false;
        viewAs.setAttribute('aria-label', `View as ${user.display_name || user.username}`);
        viewAs.addEventListener('click', async () => {
          viewAs.disabled = true;
          try {
            await startViewAs(deps.api, user.id, deps.reloadTo);
          } catch (error) {
            toast.show({ message: errorText(error), tone: 'danger' });
            viewAs.disabled = false;
          }
        });
      } else {
        viewAs.remove();
      }

      const drawSummary = () => {
        titleEl.textContent = user.display_name || user.username;
        usernameEl.textContent = user.username;
        detailsEl.replaceChildren(detailsList(user));
      };

      /** Keeps the If-Match value current after an action that returned no ETag. */
      const refreshEtag = async () => {
        try {
          etag = (await deps.api.get(path)).etag;
        } catch {
          // A later save reports 412 and asks for a reload.
        }
      };

      /**
       * @param {any} next
       * @param {string | null} nextEtag
       */
      const update = (next, nextEtag) => {
        if (next && typeof next === 'object') user = { ...user, ...next };
        if (nextEtag) etag = nextEtag;
        else void refreshEtag();
        drawSummary();
      };

      // ----- Edit name and email -----
      if (canManage) {
        const card = html`<section class="card" aria-labelledby="user-edit-title">
          <div class="card__head"><h2 class="card__title" id="user-edit-title">Name and email</h2></div>
          <div class="card__body">
            <form class="stack" data-form="profile" novalidate>
              ${formAlert()}
              <app-form-field label="Display name" required>
                <input class="input" name="display_name" autocomplete="off" maxlength="120" />
              </app-form-field>
              <app-form-field label="Email">
                <input class="input" type="email" name="email" autocomplete="off" maxlength="254" />
              </app-form-field>
              <div class="btn-row"><button type="submit" class="btn btn--primary">Save changes</button></div>
            </form>
          </div>
        </section>`;
        const form = /** @type {HTMLFormElement} */ (card.querySelector('form'));
        const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
        const nameInput = /** @type {HTMLInputElement} */ (form.elements.namedItem('display_name'));
        const emailInput = /** @type {HTMLInputElement} */ (form.elements.namedItem('email'));
        nameInput.value = user.display_name ?? '';
        emailInput.value = user.email ?? '';
        const binding = bindForm(form, {
          onSubmit: async () => {
            showAlert(alert, '');
            const displayName = nameInput.value.trim();
            if (!displayName) {
              binding.setErrors({ display_name: 'Enter a display name.' });
              return;
            }
            try {
              const result = await deps.api.patch(
                path,
                { display_name: displayName, email: emailInput.value.trim() || null },
                { ifMatch: etag ?? undefined },
              );
              update(result.data, result.etag);
              nameInput.value = user.display_name ?? '';
              emailInput.value = user.email ?? '';
              toast.show({ message: 'Changes saved.', tone: 'success' });
            } catch (error) {
              if (error instanceof ApiError && error.status === 412) {
                showAlert(alert, STALE_MESSAGE);
                return;
              }
              const mapped = withFieldErrors(error, { EMAIL_TAKEN: 'email' });
              if (isFieldError(mapped)) throw mapped;
              showAlert(alert, errorText(error));
            }
          },
        });
        bindings.push(binding);
        /** @type {HTMLElement} */ (fragment.querySelector('[data-profile-slot]')).replaceWith(card);
      }

      // ----- Linked employee (ADR 041) -----
      /** @type {FormBinding | null} */
      let employeeBinding = null;
      const drawEmployee = async () => {
        if (employeeBinding) {
          bindings = bindings.filter((b) => b !== employeeBinding);
          employeeBinding.destroy();
        }
        const picker = createEmployeePicker({
          api: deps.api,
          can: (code) => deps.session.can(code),
          preselect: user.employee_id ?? null,
          mode: 'edit',
        });
        const card = html`<section class="card" aria-labelledby="user-employee-title">
          <div class="card__head">
            <h2 class="card__title" id="user-employee-title" tabindex="-1">Linked employee</h2>
          </div>
          <div class="card__body">
            <form class="stack" data-form="employee" novalidate>
              ${formAlert()}
              <div data-picker></div>
              <div class="btn-row"><button type="submit" class="btn btn--primary">Save link</button></div>
            </form>
          </div>
        </section>`;
        /** @type {HTMLElement} */ (card.querySelector('[data-picker]')).replaceWith(picker.fragment);
        const form = /** @type {HTMLFormElement} */ (card.querySelector('form'));
        const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
        const binding = bindForm(form, {
          onSubmit: async () => {
            showAlert(alert, '');
            if (!picker.changed()) return;
            const reason = picker.reason();
            if (!reason) {
              binding.setErrors({ link_reason: 'Enter a reason for changing the employee link.' });
              return;
            }
            try {
              const employeeId = picker.value();
              const previousEmployeeId = user.employee_id ?? null;
              let result;
              try {
                result = await deps.api.patch(
                  path,
                  { employee_id: employeeId, reason },
                  { ifMatch: etag ?? undefined },
                );
              } catch (error) {
                // The user ETag also covers fields edited in other cards. If those changed while this
                // form was open, refresh the ETag and retry only when the employee link is still the
                // value this form started from. A concurrent link change remains a real conflict.
                if (!(error instanceof ApiError) || error.status !== 412) throw error;
                const latest = await deps.api.get(path);
                if ((latest.data.employee_id ?? null) !== previousEmployeeId) throw error;
                update(latest.data, latest.etag);
                result = await deps.api.patch(
                  path,
                  { employee_id: employeeId, reason },
                  { ifMatch: etag ?? undefined },
                );
              }
              update(result.data, result.etag);
              binding.markClean();
              const message = picker.value()
                ? 'The account is linked to the employee.'
                : 'The employee link was removed.';
              toast.show({ message, tone: 'success' });
              await drawEmployee();
              /** @type {HTMLElement | null} */ (employeeSlot.querySelector('#user-employee-title'))?.focus();
            } catch (error) {
              if (error instanceof ApiError && error.status === 412) {
                showAlert(alert, STALE_MESSAGE);
                return;
              }
              const mapped = withFieldErrors(error, {
                EMPLOYEE_NOT_FOUND: 'employee_id',
                EMPLOYEE_ALREADY_LINKED: 'employee_id',
              });
              if (isFieldError(mapped)) throw mapped;
              showAlert(alert, errorText(error));
            }
          },
        });
        employeeBinding = binding;
        bindings.push(binding);
        employeeSlot.replaceChildren(card);
        await picker.ready();
      };

      // ----- Roles editor -----
      /** @type {FormBinding | null} */
      let rolesBinding = null;
      const drawRoles = () => {
        if (rolesBinding) {
          bindings = bindings.filter((b) => b !== rolesBinding);
          rolesBinding.destroy();
        }
        const chooser = createRoleChooser({
          roles,
          held: (user.roles ?? []).map((/** @type {{ code: string }} */ r) => r.code),
          canGrantPrivileged: deps.session.can('users.grant_privileged'),
          mode: 'edit',
        });
        const card = html`<section class="card" aria-labelledby="user-roles-title">
          <div class="card__head"><h2 class="card__title" id="user-roles-title" tabindex="-1">Roles</h2></div>
          <div class="card__body">
            <form class="stack" data-form="roles" novalidate>
              ${formAlert()}
              <div data-chooser></div>
              <div class="btn-row"><button type="submit" class="btn btn--primary">Save roles</button></div>
            </form>
          </div>
        </section>`;
        /** @type {HTMLElement} */ (card.querySelector('[data-chooser]')).replaceWith(chooser.fragment);
        const form = /** @type {HTMLFormElement} */ (card.querySelector('form'));
        const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
        const binding = bindForm(form, {
          onSubmit: async () => {
            showAlert(alert, '');
            const reason = chooser.reason();
            if (reason !== undefined && !reason) {
              binding.setErrors({ reason: 'Enter a reason for changing privileged roles.' });
              return;
            }
            try {
              const result = await deps.api.put(`${path}/roles`, {
                roles: chooser.selected(),
                ...(reason ? { reason } : {}),
              });
              update(result.data, result.etag);
              binding.markClean();
              drawRoles();
              toast.show({ message: 'Roles saved.', tone: 'success' });
              /** @type {HTMLElement | null} */ (rolesSlot.querySelector('#user-roles-title'))?.focus();
            } catch (error) {
              const mapped = withFieldErrors(error, {
                ROLE_GRANT_FORBIDDEN: 'roles',
                SUPER_ADMIN_LIMIT: 'roles',
                USER_SELF_MODIFICATION: 'roles',
              });
              if (isFieldError(mapped)) throw mapped;
              showAlert(alert, errorText(error));
            }
          },
        });
        rolesBinding = binding;
        bindings.push(binding);
        rolesSlot.replaceChildren(card);
      };

      // ----- Actions -----
      const drawActions = () => {
        const card = html`<section class="card" aria-labelledby="user-actions-title">
          <div class="card__head">
            <h2 class="card__title" id="user-actions-title" tabindex="-1">Account actions</h2>
          </div>
          <div class="card__body stack">
            <div class="alert alert--danger" role="alert" tabindex="-1" data-form-alert hidden>
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
              <span data-form-alert-text></span>
            </div>
            ${
              self
                ? html`<p>
                    You can't change your own roles or status. Use My account for your password and two-step
                    verification.
                  </p>`
                : html`<div class="btn-row">
                    ${ACTIONS.filter((a) => a.when(user)).map(
                      (a) =>
                        html`<button
                          type="button"
                          class="${a.danger ? 'btn btn--danger-ghost' : 'btn btn--neutral'}"
                          data-action="${a.path}"
                        >
                          ${a.label}
                        </button>`,
                    )}
                  </div>`
            }
          </div>
        </section>`;
        const alert = /** @type {HTMLElement} */ (card.querySelector('[data-form-alert]'));
        for (const button of card.querySelectorAll('[data-action]')) {
          const action = ACTIONS.find((a) => a.path === button.getAttribute('data-action'));
          if (action) button.addEventListener('click', () => void run(action, alert));
        }
        actionsSlot.replaceChildren(card);
      };

      /**
       * @param {UserAction} action
       * @param {HTMLElement} alert
       */
      const run = async (action, alert) => {
        showAlert(alert, '');
        /** @type {{ reason: string } | undefined} */
        let body;
        if (action.reason) {
          const reason = await askReason({
            title: action.title,
            body: action.body,
            confirmLabel: action.confirmLabel,
            danger: action.danger,
          });
          if (reason === null) return;
          body = { reason };
        } else {
          const ok = await confirm({
            title: action.title,
            body: action.body,
            confirmLabel: action.confirmLabel,
            danger: action.danger,
          });
          if (!ok) return;
        }
        try {
          const result = await deps.api.post(`${path}/${action.path}`, body);
          update(result.data, result.etag);
          drawActions();
          const oneTime = result.meta?.one_time_password;
          if (typeof oneTime === 'string' && oneTime) {
            await showSecrets({
              heading: 'One-time password',
              intro: `Give this password to ${user.display_name || user.username} in person. They must change it when they sign in.`,
              secrets: [oneTime],
            });
          }
          toast.show({ message: action.done, tone: 'success' });
          announce(action.done);
          /** @type {HTMLElement | null} */ (actionsSlot.querySelector('#user-actions-title'))?.focus();
        } catch (error) {
          const current = /** @type {HTMLElement | null} */ (actionsSlot.querySelector('[data-form-alert]'));
          showAlert(current ?? alert, errorText(error));
        }
      };

      drawSummary();
      if (canManage && !self) drawRoles();
      if (canManage && !self && deps.session.can('employees.read_directory')) await drawEmployee();
      if (canManage) drawActions();
      /** @type {HTMLElement} */ (fragment.querySelector('[data-extensions]')).replaceChildren(
        extensionSections(user.extensions),
      );
      for (const slot of fragment.querySelectorAll(
        '[data-profile-slot], [data-employee-slot]:empty, [data-roles-slot]:empty, [data-actions-slot]:empty',
      )) {
        slot.remove();
      }
      container.replaceChildren(fragment);
    },
    destroy() {
      for (const binding of bindings) binding.destroy();
      bindings = [];
    },
  };
}

/** @param {any} user */
function detailsList(user) {
  return html`<dl class="detail-list">
    <dt>Status</dt>
    <dd>${statusTag(user.status)}</dd>
    <dt>Username</dt>
    <dd class="num">${user.username ?? ''}</dd>
    <dt>Email</dt>
    <dd>${user.email || 'Not set'}</dd>
    <dt>Roles</dt>
    <dd>${roleTags(user.roles)}</dd>
    <dt>Two-step verification</dt>
    <dd>${mfaTag(Boolean(user.mfa_enrolled))}</dd>
    <dt>Locked until</dt>
    <dd>${user.locked_until ? formatDateTime(user.locked_until) : 'Not locked'}</dd>
    <dt>Last sign-in</dt>
    <dd>${user.last_login_at ? formatDateTime(user.last_login_at) : 'Never'}</dd>
    <dt>Must change password</dt>
    <dd>${user.must_change_password ? 'Yes' : 'No'}</dd>
  </dl>`;
}

/** @param {unknown} value */
function displayValue(value) {
  if (value === null || value === undefined || value === '') return '—';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

/**
 * Extension-slot entries (`{ key: { title, data } }`) as cards with a key/value list.
 * @param {unknown} extensions
 */
function extensionSections(extensions) {
  if (!extensions || typeof extensions !== 'object' || Array.isArray(extensions)) return html``;
  return html`${Object.entries(extensions).map(([key, entry]) => {
    const title = typeof entry?.title === 'string' && entry.title ? entry.title : key;
    const data = entry?.data;
    const pairs = data && typeof data === 'object' && !Array.isArray(data) ? Object.entries(data) : [['Value', data]];
    const headingId = `user-extension-${key.replace(/[^A-Za-z0-9_-]/g, '-')}`;
    const custom = extensionRenderer(key);
    if (custom) {
      return html`<section class="card" data-extension="${key}">
        <div class="card__head"><h2 class="card__title" id="${headingId}">${title}</h2></div>
        <div class="card__body">${custom(data)}</div>
      </section>`;
    }
    return html`<section class="card" data-extension="${key}">
      <div class="card__head"><h2 class="card__title" id="${headingId}">${title}</h2></div>
      <div class="card__body">
        <dl class="detail-list">
          ${pairs.map(
            ([k, v]) =>
              html`<dt>${k}</dt>
                <dd>${displayValue(v)}</dd>`,
          )}
        </dl>
      </div>
    </section>`;
  })}`;
}

export default createUserDetailPage();
