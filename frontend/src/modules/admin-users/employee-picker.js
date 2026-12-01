// @ts-check
/**
 * The employee picker on the create user form (spec 07, ADR 024 and ADR 028 item 3). Needs
 * `employees.read_directory`: it searches active employees by name or number through
 * `GET /employees?filter[q]=` (directory fields only) and fills a native select, so it works with
 * touch, mouse, keyboard and screen readers without a custom combobox.
 */
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';

/**
 * @typedef {object} EmployeePicker
 * @property {DocumentFragment} fragment
 * @property {() => string | null} value
 * @property {() => Promise<void>} ready Resolves once a prefilled employee has loaded.
 */

/** @param {{ id: string, employee_no: string, display_name: string }} e */
const optionText = (e) => `${e.employee_no} · ${e.display_name}`;

/**
 * @param {{ api: import('../../core/api-client.js').ApiClient, can: (code: string) => boolean, preselect?: string | null }} options
 * @returns {EmployeePicker}
 */
export function createEmployeePicker({ api, can, preselect = null }) {
  const fragment = html`<fieldset class="field choice-group" data-employee-picker>
    <legend class="field__label">Employee</legend>
    <p class="field__hint">Optional. Link the account to the employee who will use it. One account per employee.</p>
    <div class="input-group">
      <label class="visually-hidden" for="employee-picker-search">Search employees by name or employee number</label>
      <input
        class="input"
        type="search"
        id="employee-picker-search"
        autocomplete="off"
        maxlength="100"
        placeholder="Name or employee no."
      />
      <button type="button" class="btn btn--neutral" data-find>Find</button>
    </div>
    <p class="field__hint" role="status" data-picker-status></p>
    <app-form-field label="Linked employee">
      <select class="select" name="employee_id">
        <option value="">No employee</option>
      </select>
    </app-form-field>
  </fieldset>`;

  const search = /** @type {HTMLInputElement} */ (fragment.querySelector('input[type="search"]'));
  const select = /** @type {HTMLSelectElement} */ (fragment.querySelector('select'));
  const status = /** @type {HTMLElement} */ (fragment.querySelector('[data-picker-status]'));
  const find = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-find]'));

  /** @param {Array<{ id: string, employee_no: string, display_name: string }>} rows */
  const fill = (rows) => {
    const keep = select.value;
    const kept = keep ? select.querySelector(`option[value="${CSS.escape(keep)}"]`) : null;
    select.replaceChildren(html`<option value="">No employee</option>`);
    if (kept && !rows.some((r) => r.id === keep)) select.append(kept);
    select.append(html`${rows.map((r) => html`<option value="${r.id}">${optionText(r)}</option>`)}`);
    select.value = keep;
  };

  const run = async () => {
    const q = search.value.trim();
    if (!q) {
      status.textContent = 'Enter a name or employee number.';
      search.focus();
      return;
    }
    find.disabled = true;
    status.textContent = 'Searching…';
    try {
      const result = await api.get('/employees', { query: { filter: { q, status: 'active' }, page: { size: 10 } } });
      const rows = Array.isArray(result.data) ? result.data : [];
      fill(rows);
      status.textContent =
        rows.length === 0 ? 'No active employee matches.' : `${rows.length} found. Choose one below.`;
    } catch {
      status.textContent = 'The search failed. Try again.';
    } finally {
      find.disabled = false;
    }
  };

  find.addEventListener('click', () => void run());
  search.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    void run();
  });

  /** A profile link passes ?employee=<id>; with employees.read the label comes from the record. */
  const ready = async () => {
    if (!preselect || !/^[0-9A-HJKMNP-TV-Z]{26}$/.test(preselect)) return;
    let label = 'The employee from the profile';
    if (can('employees.read')) {
      try {
        const result = await api.get(`/employees/${encodeURIComponent(preselect)}`);
        if (result.data) label = optionText(result.data);
      } catch {
        return;
      }
    }
    select.append(html`<option value="${preselect}">${label}</option>`);
    select.value = preselect;
  };

  return { fragment, value: () => select.value || null, ready };
}
