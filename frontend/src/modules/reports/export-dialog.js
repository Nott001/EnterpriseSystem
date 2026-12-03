// @ts-check
/**
 * The export dialog (spec 11 §3.5, ADR 035 items 12–14): a required reason, an optional column picker and sensitive
 * columns offered only to users who may reveal them; then `POST /reports/exports`. The API client opens the step-up
 * dialog when the server asks for it. A CSV is queued and watched until ready; a print export opens the print view.
 *
 * Columns are sent only when the user ticks a sensitive column or the dialog shows a column picker; otherwise the
 * server's default columns apply.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import { goTo } from './deps.js';
import { exportWatch } from './export-watch.js';
import { errorText } from './shared.js';

/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

/**
 * @typedef {object} ExportOptions
 * @property {Pick<import('./deps.js').ReportsDeps, 'api' | 'session' | 'navigate'>} deps
 * @property {string} report Export key, e.g. `sales.daily`.
 * @property {string} title Shown in the heading.
 * @property {'csv' | 'pdf'} format
 * @property {Record<string, unknown>} params The report's filters as the server takes them.
 * @property {Array<[string, string, boolean]>} [columns] A column picker: [key, label, ticked by default].
 * @property {string[]} [defaultColumns] The server's defaults, sent with any ticked sensitive column.
 * @property {Array<[string, string, string]>} [sensitive] [key, label, permission(s) needed].
 * @property {{ watch: (id: string) => void }} [watcher]
 * @property {(path: string) => void} [openPrint]
 */

/**
 * Opens the dialog; resolves with the created export, or null when cancelled.
 * @param {ExportOptions} options
 * @returns {Promise<Record<string, any> | null>}
 */
export function openExportDialog(options) {
  const { deps, report, title, format, params, columns = [], defaultColumns = [] } = options;
  // An empty permission means the caller has already checked (the People page knows what may be revealed).
  const sensitive = (options.sensitive ?? []).filter(([, , permission]) => !permission || deps.session.can(permission));
  const box = (/** @type {string} */ key, /** @type {string} */ label, /** @type {string} */ name) =>
    html`<label class="check"><input type="checkbox" name="${name}" value="${key}" /><span>${label}</span></label>`;
  const csv = format === 'csv';
  const heading = `${csv ? 'Export CSV' : 'Print'}: ${title}`;

  const fragment = html`<app-modal size="md" heading="${heading}" data-export-dialog>
    <form class="stack" novalidate data-export-form>
      <p class="text-muted">
        ${
          csv
            ? 'The file is built in the background. You can keep working; we tell you when it is ready.'
            : 'Opens a print view with your name and the time as a watermark. Up to 5,000 rows.'
        }
      </p>
      ${
        columns.length > 0
          ? html`<fieldset class="field choice-group">
              <legend class="field__label">Columns</legend>
              <div class="choice-list choice-list--columns">${columns.map(([k, l]) => box(k, l, 'columns'))}</div>
            </fieldset>`
          : null
      }
      ${
        sensitive.length > 0
          ? html`<fieldset class="field choice-group">
              <legend class="field__label">Sensitive columns</legend>
              <p class="field__hint">Included only when ticked. The export is recorded in the audit log.</p>
              <div class="choice-list choice-list--columns">${sensitive.map(([k, l]) => box(k, l, 'sensitive'))}</div>
            </fieldset>`
          : null
      }
      <app-form-field label="Reason" hint="Recorded in the audit log." required>
        <textarea class="textarea" name="reason" maxlength="255"></textarea>
      </app-form-field>
      <p class="alert alert--danger" role="alert" data-export-error hidden></p>
    </form>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--primary" data-ok>${csv ? 'Start export' : 'Open print view'}</button>
    </div>
  </app-modal>`;

  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('[data-export-form]'));
  const reasonField = /** @type {HTMLElement} */ (modal.querySelector('app-form-field'));
  const reason = /** @type {HTMLTextAreaElement} */ (modal.querySelector('textarea[name="reason"]'));
  const error = /** @type {HTMLElement} */ (modal.querySelector('[data-export-error]'));
  const ok = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-ok]'));
  for (const input of /** @type {NodeListOf<HTMLInputElement>} */ (modal.querySelectorAll('input[name="columns"]'))) {
    input.checked = columns.some(([k, , on]) => k === input.value && on);
  }
  /** @type {Record<string, any> | null} */
  let created = null;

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
    const ticked = (/** @type {string} */ name) =>
      Array.from(form.querySelectorAll(`input[name="${name}"]:checked`)).map(
        (i) => /** @type {HTMLInputElement} */ (i).value,
      );
    const picked = ticked('columns');
    const extra = ticked('sensitive');
    if (columns.length > 0 && picked.length === 0) {
      error.textContent = 'Tick at least one column.';
      error.hidden = false;
      return;
    }
    const chosen = columns.length > 0 ? [...picked, ...extra] : extra.length > 0 ? [...defaultColumns, ...extra] : null;
    ok.disabled = true;
    ok.setAttribute('aria-busy', 'true');
    try {
      const { data } = await deps.api.post('/reports/exports', {
        report,
        format,
        reason: text,
        params,
        ...(chosen ? { columns: chosen } : {}),
      });
      created = data;
      if (csv) {
        (options.watcher ?? exportWatch(deps.api)).watch(data.id);
        announce('Export started. We will tell you when it is ready.');
      } else {
        // Same tab: a window opened after an await is often blocked as a pop-up.
        (options.openPrint ?? ((path) => goTo(deps, path)))(`/reports/exports/${data.id}/print`);
      }
      modal.close('confirm');
    } catch (e) {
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
        resolve(created);
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}
