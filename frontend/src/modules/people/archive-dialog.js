// @ts-check
/**
 * The archive (separation) dialog: a separation date (on or before today, not before the hire
 * date) and a required reason. Resolves `{ date_separated, reason }`, or null when cancelled.
 */
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';

/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

/**
 * @param {{ today: string, dateHired: string }} options ISO dates (YYYY-MM-DD)
 * @returns {Promise<{ date_separated: string, reason: string } | null>}
 */
export function askSeparation({ today, dateHired }) {
  const fragment = html`<app-modal size="sm" heading="Archive this employee?" data-archive-dialog>
    <p>The employee is marked separated and a linked user account is disabled and signed out. The record is kept.</p>
    <app-form-field label="Separation date" required>
      <input class="input" type="date" name="date_separated" min="${dateHired}" max="${today}" />
    </app-form-field>
    <app-form-field label="Reason" hint="Recorded in the audit log." required>
      <textarea class="textarea" name="reason" maxlength="255"></textarea>
    </app-form-field>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--danger" data-ok>Archive employee</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const [dateField, reasonField] = /** @type {HTMLElement[]} */ (Array.from(modal.querySelectorAll('app-form-field')));
  const date = /** @type {HTMLInputElement} */ (modal.querySelector('input[name="date_separated"]'));
  const reason = /** @type {HTMLTextAreaElement} */ (modal.querySelector('textarea[name="reason"]'));
  date.value = today;
  /** @type {{ date_separated: string, reason: string } | null} */
  let answer = null;

  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));
  modal.querySelector('[data-ok]')?.addEventListener('click', () => {
    dateField.removeAttribute('error');
    reasonField.removeAttribute('error');
    const when = date.value;
    const text = reason.value.trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(when)) {
      dateField.setAttribute('error', 'Enter the separation date.');
      date.focus();
      return;
    }
    if (when > today || when < dateHired) {
      dateField.setAttribute('error', `Choose a date from ${dateHired} to ${today}.`);
      date.focus();
      return;
    }
    if (!text) {
      reasonField.setAttribute('error', 'Enter a reason.');
      reason.focus();
      return;
    }
    answer = { date_separated: when, reason: text };
    modal.close('confirm');
  });

  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      () => {
        modal.remove();
        resolve(answer);
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}
