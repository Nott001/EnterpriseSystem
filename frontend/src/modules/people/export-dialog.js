// @ts-check
/**
 * The employee CSV export dialog (spec 07 §4, ADR 028 item 12): column ticks, a required reason,
 * then `GET /employees/export` through the raw client (re-auth is handled by the API client).
 * Sensitive columns are offered only when the caller may reveal them.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import { downloadName, saveBlob } from './download.js';
import { errorText, SENSITIVE_LABELS } from './shared.js';

/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */
/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

/** Non-sensitive columns: [key, label, ticked by default]. */
export const PLAIN_COLUMNS = /** @type {const} */ ([
  ['employee_no', 'Employee no.', true],
  ['surname', 'Surname', true],
  ['first_name', 'First name', true],
  ['middle_name', 'Middle name', true],
  ['suffix', 'Suffix', true],
  ['department', 'Department', true],
  ['position', 'Position', true],
  ['employment_status', 'Employment status', true],
  ['status', 'Status', true],
  ['date_hired', 'Date hired', true],
  ['date_separated', 'Date separated', false],
  ['sex', 'Sex', false],
  ['city', 'City', false],
  ['province', 'Province', false],
  ['zip_code', 'ZIP code', false],
  ['basic_rate_centavos', 'Basic rate (centavos)', false],
  ['honorarium_rate_centavos', 'Honorarium rate (centavos)', false],
  ['other_rate_centavos', 'Other rate (centavos)', false],
  ['default_basic_hours_x100', 'Default basic hours (× 100)', false],
  ['payroll_group', 'Payroll group', false],
  ['bank_name', 'Bank', false],
]);

/**
 * Opens the dialog; resolves when it closes.
 * @param {{ deps: PeopleDeps, filters: Record<string, string | undefined>, revealable: string[] }} options
 * @returns {Promise<void>}
 */
export function openExportDialog({ deps, filters, revealable }) {
  const sensitive = Object.keys(SENSITIVE_LABELS).filter((f) => revealable.includes(f));
  const box = (/** @type {string} */ key, /** @type {string} */ label) =>
    html`<label class="check"><input type="checkbox" name="columns" value="${key}" /><span>${label}</span></label>`;
  /** @type {Set<string>} */
  const ticked = new Set(PLAIN_COLUMNS.filter(([, , on]) => on).map(([key]) => key));

  const fragment = html`<app-modal size="md" heading="Export employees" data-export-dialog>
    <form class="stack" novalidate data-export-form>
      <fieldset class="field choice-group">
        <legend class="field__label">Columns</legend>
        <div class="choice-list choice-list--columns">${PLAIN_COLUMNS.map(([key, label]) => box(key, label))}</div>
      </fieldset>
      ${
        sensitive.length > 0
          ? html`<fieldset class="field choice-group">
              <legend class="field__label">Sensitive columns</legend>
              <p class="field__hint">Included only when ticked. The export is recorded in the audit log.</p>
              <div class="choice-list choice-list--columns">${sensitive.map((f) => box(f, SENSITIVE_LABELS[f]))}</div>
            </fieldset>`
          : null
      }
      <app-form-field label="Reason" hint="Recorded in the audit log." required>
        <textarea class="textarea" name="reason" maxlength="500"></textarea>
      </app-form-field>
      <p class="alert alert--danger" role="alert" data-export-error hidden></p>
    </form>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--primary" data-ok>
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-download"></use></svg>
        <span>Download</span>
      </button>
    </div>
  </app-modal>`;

  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('[data-export-form]'));
  const reasonField = /** @type {HTMLElement} */ (modal.querySelector('app-form-field'));
  const reason = /** @type {HTMLTextAreaElement} */ (modal.querySelector('textarea[name="reason"]'));
  const error = /** @type {HTMLElement} */ (modal.querySelector('[data-export-error]'));
  const ok = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-ok]'));
  for (const input of /** @type {NodeListOf<HTMLInputElement>} */ (modal.querySelectorAll('input[name="columns"]'))) {
    input.checked = ticked.has(input.value);
  }

  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));
  reason.addEventListener('input', () => {
    if (reason.value.trim()) reasonField.removeAttribute('error');
  });
  ok.addEventListener('click', async () => {
    error.hidden = true;
    const text = reason.value.trim();
    if (!text) {
      reasonField.setAttribute('error', 'Enter a reason.');
      reason.focus();
      return;
    }
    const columns = Array.from(form.querySelectorAll('input[name="columns"]:checked')).map(
      (i) => /** @type {HTMLInputElement} */ (i).value,
    );
    if (columns.length === 0) {
      error.textContent = 'Tick at least one column.';
      error.hidden = false;
      return;
    }
    ok.disabled = true;
    ok.setAttribute('aria-busy', 'true');
    try {
      const response = await deps.raw('GET', '/employees/export', {
        // Indexed keys (columns[0]=…) so Laravel reads an array; the client joins plain arrays with commas.
        query: { reason: text, columns: Object.fromEntries(columns.map((c, i) => [i, c])), filter: filters },
        accept: 'text/csv',
      });
      saveBlob(await response.blob(), downloadName(response.headers.get('Content-Disposition'), 'employees.csv'));
      announce('The CSV file is downloading.');
      modal.close('confirm');
    } catch (e) {
      // A field error names the problem better than the summary title ("1 field needs attention").
      const fieldMessage = e instanceof ApiError ? Object.values(e.errors).flat()[0] : undefined;
      if (fieldMessage && e instanceof ApiError && e.errors.reason)
        reasonField.setAttribute('error', String(fieldMessage));
      error.textContent = fieldMessage ? String(fieldMessage) : errorText(e);
      error.hidden = false;
      announce(error.textContent, 'assertive');
    } finally {
      ok.disabled = false;
      ok.removeAttribute('aria-busy');
    }
  });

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
