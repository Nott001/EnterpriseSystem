// @ts-check
/**
 * "Verify chain" (spec 06 §2): a date-range dialog that posts `/audit-logs/verify` with the
 * calendar days converted to a half-open UTC range in the company time zone. The API client
 * runs re-auth first when the server asks. The result (`valid`, `checked`,
 * `first_invalid_id`) goes into a `role="status"` region that exists from the start, so screen
 * readers announce it.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import { dayRangeToUtc, daysBefore, daysInclusive, todayIn } from './date-range.js';

/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

export const MAX_VERIFY_DAYS = 366;
const count = new Intl.NumberFormat('en-US');

/** @param {number} n */
function entries(n) {
  return `${count.format(n)} ${n === 1 ? 'entry' : 'entries'} checked.`;
}

/**
 * Opens the dialog; resolves when it closes.
 * @param {{ api: import('../../core/api-client.js').ApiClient, timeZone: string }} options
 * @returns {Promise<void>}
 */
export function openVerifyDialog({ api, timeZone }) {
  const today = todayIn(timeZone);
  const fragment = html`<app-modal size="sm" heading="Verify the audit chain">
    <p>Checks that no entry in these days was changed or removed. Dates are in the company time zone.</p>
    <div class="form-grid">
      <app-form-field label="From" required>
        <input class="input" type="date" name="verify_from" />
      </app-form-field>
      <app-form-field label="To" required hint="Up to 366 days.">
        <input class="input" type="date" name="verify_to" />
      </app-form-field>
    </div>
    <div class="verify-result" role="status" aria-live="polite" data-verify-result></div>
    <div slot="footer">
      <button type="button" class="btn btn--neutral" data-close>Close</button>
      <button type="button" class="btn btn--primary" data-verify>
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-check-circle"></use></svg>
        <span>Verify</span>
      </button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const from = /** @type {HTMLInputElement} */ (modal.querySelector('[name="verify_from"]'));
  const to = /** @type {HTMLInputElement} */ (modal.querySelector('[name="verify_to"]'));
  const result = /** @type {HTMLElement} */ (modal.querySelector('[data-verify-result]'));
  const verify = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-verify]'));
  from.value = daysBefore(today, 29);
  to.value = today;
  from.max = today;
  to.max = today;

  /** @param {HTMLInputElement} input @param {string} message */
  const fieldError = (input, message) => {
    const host = input.closest('app-form-field');
    if (message) host?.setAttribute('error', message);
    else host?.removeAttribute('error');
  };

  /** @param {DocumentFragment | string} content @param {'success' | 'danger' | ''} tone */
  const show = (content, tone) => {
    result.className = `verify-result${tone ? ` alert alert--${tone}` : ''}`;
    result.replaceChildren(content);
  };

  const run = async () => {
    fieldError(from, '');
    fieldError(to, '');
    if (!from.value || !to.value) {
      fieldError(from.value ? to : from, 'Choose a date.');
      (from.value ? to : from).focus();
      return;
    }
    if (to.value < from.value) {
      fieldError(to, 'The end date must be on or after the start date.');
      to.focus();
      return;
    }
    if (daysInclusive(from.value, to.value) > MAX_VERIFY_DAYS) {
      fieldError(to, 'Choose a range of 366 days or less.');
      to.focus();
      return;
    }
    const range = dayRangeToUtc(from.value, to.value, timeZone);
    verify.disabled = true;
    verify.setAttribute('aria-busy', 'true');
    show('Verifying…', '');
    try {
      const answer = await api.post('/audit-logs/verify', { from: range.from, to: range.to });
      const { valid, checked, first_invalid_id: firstInvalid } = answer.data ?? {};
      if (valid) {
        show(`The chain is intact. ${entries(Number(checked) || 0)}`, 'success');
      } else {
        show(
          html`<span
            >The chain is broken. ${entries(Number(checked) || 0)} First invalid entry:
            <span class="audit-hash">${String(firstInvalid ?? 'unknown')}</span>.</span
          >`,
          'danger',
        );
      }
    } catch (error) {
      const text = error instanceof ApiError ? error.detail || error.title : 'Something went wrong. Try again.';
      show(`Verification did not run. ${text}`, 'danger');
    } finally {
      verify.disabled = false;
      verify.removeAttribute('aria-busy');
    }
  };

  verify.addEventListener('click', () => void run());
  modal.querySelector('[data-close]')?.addEventListener('click', () => modal.close('cancel'));

  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      () => {
        modal.remove();
        resolve();
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}
