// @ts-check
/**
 * Role checkboxes in a fieldset, shared by the create form and the roles editor.
 *
 * - Privileged roles are disabled without `users.grant_privileged`, described by a hint.
 *   A disabled role the user already holds stays checked and is still sent, so saving
 *   other changes never drops it.
 * - Choosing privileged roles reveals a required "Reason" (create: any privileged role
 *   ticked; edit: a privileged role added or removed).
 */
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';

/**
 * @typedef {object} RoleInfo
 * @property {string} code
 * @property {string} name
 * @property {boolean} is_privileged
 * @property {boolean} requires_mfa
 */

let chooserCount = 0;

/**
 * @param {{ roles: RoleInfo[], held?: string[], canGrantPrivileged: boolean, mode: 'create' | 'edit' }} options
 */
export function createRoleChooser({ roles, held = [], canGrantPrivileged, mode }) {
  const id = `role-chooser-${++chooserCount}`;
  const hintId = `${id}-hint`;
  const privileged = new Set(roles.filter((r) => r.is_privileged).map((r) => r.code));
  const initial = new Set(held);

  const fragment = html`<fieldset class="field choice-group">
      <legend class="field__label">Roles</legend>
      <p class="field__hint" id="${hintId}">
        ${
          canGrantPrivileged
            ? 'Privileged roles need a reason, which is recorded in the audit log.'
            : 'Privileged roles can only be granted by someone with permission to grant privileged roles.'
        }
      </p>
      <div class="choice-list">
        ${roles.map((role) => {
          const locked = role.is_privileged && !canGrantPrivileged;
          return html`<label class="check">
            <input
              type="checkbox"
              name="roles"
              value="${role.code}"
              aria-describedby="${role.is_privileged ? hintId : ''}"
            />
            <span>${role.name}</span>
            ${role.is_privileged ? html`<span class="tag tag--amber">Privileged</span>` : null}
            ${locked ? html`<span class="visually-hidden">(not available to you)</span>` : null}
          </label>`;
        })}
      </div>
    </fieldset>
    <div data-reason hidden>
      <app-form-field label="Reason" hint="Why these roles are being changed. Recorded in the audit log.">
        <textarea class="textarea" name="reason" maxlength="500"></textarea>
      </app-form-field>
    </div>`;

  const boxes = /** @type {HTMLInputElement[]} */ (Array.from(fragment.querySelectorAll('input[name="roles"]')));
  for (const box of boxes) {
    box.checked = initial.has(box.value);
    box.disabled = privileged.has(box.value) && !canGrantPrivileged;
    if (!box.getAttribute('aria-describedby')) box.removeAttribute('aria-describedby');
  }
  const reasonWrap = /** @type {HTMLElement} */ (fragment.querySelector('[data-reason]'));
  const reasonField = /** @type {HTMLElement} */ (reasonWrap.querySelector('app-form-field'));
  const reason = /** @type {HTMLTextAreaElement} */ (reasonWrap.querySelector('textarea'));

  const selected = () => boxes.filter((b) => b.checked).map((b) => b.value);

  const needsReason = () => {
    const now = new Set(selected());
    if (mode === 'create') return [...now].some((code) => privileged.has(code));
    const changed = [...now].filter((c) => !initial.has(c)).concat([...initial].filter((c) => !now.has(c)));
    return changed.some((code) => privileged.has(code));
  };

  const sync = () => {
    const show = needsReason();
    reasonWrap.hidden = !show;
    reasonField.toggleAttribute('required', show);
    reason.required = show;
  };

  for (const box of boxes) box.addEventListener('change', sync);
  sync();

  return {
    fragment,
    /** Codes of the ticked roles, including held roles the editor cannot change. */
    selected,
    needsReason,
    /** The trimmed reason when one is needed, else undefined. */
    reason: () => (needsReason() ? reason.value.trim() : undefined),
  };
}
