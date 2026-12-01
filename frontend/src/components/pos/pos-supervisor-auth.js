// @ts-check
/**
 * `requestSupervisor(api, { action, saleId, shiftId, reason })`: the supervisor approval dialog (spec 09 §5).
 *
 * The supervisor types their username, password and, if they use an authenticator app, the 6-digit code, on
 * this terminal. `POST /pos/authorizations` returns a single-use authorization valid for 2 minutes; the dialog
 * resolves its id, or null when cancelled. Wrong credentials, self-authorization and lockout show in the dialog.
 */
import { html } from '../../core/html.js';
import { field, posDialog } from './pos-dialog.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

/** @type {Record<string, string>} */
const ACTIONS = { void: 'void this sale', refund: 'refund this sale', variance: 'accept the cash variance' };

/**
 * @param {ApiClient} api
 * @param {{ action: 'void' | 'refund' | 'variance', saleId?: string, shiftId?: string, reason?: string }} options
 * @returns {Promise<string | null>}
 */
export function requestSupervisor(api, { action, saleId, shiftId, reason }) {
  const fields = html`<p>
      A supervisor must approve to
      ${ACTIONS[action]}.${reason ? html` <span class="text-muted">${reason}</span>` : null}
    </p>
    <app-form-field label="Supervisor username" required>
      <input class="input" name="username" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="64" />
    </app-form-field>
    <app-form-field label="Password" required>
      <input class="input" type="password" name="password" autocomplete="off" maxlength="256" />
    </app-form-field>
    <app-form-field label="Authenticator code" hint="Only if the supervisor uses an authenticator app.">
      <input class="input" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="16" />
    </app-form-field>`;

  return posDialog({
    heading: 'Supervisor approval',
    size: 'sm',
    fields,
    submitLabel: 'Approve',
    async submit(form, ui) {
      const username = field(form, 'username');
      const password = /** @type {HTMLInputElement} */ (form.elements.namedItem('password')).value;
      if (username === '') {
        ui.fieldError('username', 'Enter the supervisor username.');
        return undefined;
      }
      if (password === '') {
        ui.fieldError('password', 'Enter the password.');
        return undefined;
      }
      const code = field(form, 'code');
      try {
        const { data } = await api.post('/pos/authorizations', {
          username,
          password,
          code: code === '' ? null : code,
          action,
          ...(action === 'variance' ? { shift_id: shiftId } : { sale_id: saleId }),
        });
        return String(data.id);
      } finally {
        /** @type {HTMLInputElement} */ (form.elements.namedItem('password')).value = '';
      }
    },
  });
}
