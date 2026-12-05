// @ts-check
/**
 * Live employee search used by the account-link picker and the loan dialog. Typing filters active employees
 * through `GET /employees?filter[q]=` and shows a list of matches; the native select stays the form value and
 * the no-JavaScript/keyboard fallback.
 */
import { html } from '../../core/html.js';

/**
 * @typedef {object} EmployeeHit
 * @property {string} id
 * @property {string} employee_no
 * @property {string} display_name
 */

/** @param {EmployeeHit} e */
export const optionText = (e) => `${e.employee_no} · ${e.display_name}`;

/**
 * @param {object} options
 * @param {import('../../core/api-client.js').ApiClient} options.api
 * @param {HTMLInputElement} options.input
 * @param {HTMLSelectElement} options.select
 * @param {HTMLElement} options.results
 * @param {HTMLElement} options.status
 * @param {string} [options.emptyLabel]
 * @param {number} [options.minChars]
 * @param {number} [options.pageSize]
 * @param {string} [options.prompt]
 * @returns {{ fill: (rows: EmployeeHit[]) => void, search: (q?: string) => Promise<void> }}
 */
export function wireEmployeeSearch({
  api,
  input,
  select,
  results,
  status,
  emptyLabel = 'No employee',
  minChars = 1,
  pageSize = 10,
  prompt = 'Type a name or employee number.',
}) {
  /** @type {Map<string, EmployeeHit>} */
  let found = new Map();
  let generation = 0;
  let timer = /** @type {ReturnType<typeof setTimeout> | undefined} */ (undefined);

  const syncPressed = () => {
    for (const button of results.querySelectorAll('[data-employee-id]')) {
      button.setAttribute('aria-pressed', String(button.getAttribute('data-employee-id') === select.value));
    }
  };

  /** @param {EmployeeHit[]} rows */
  const fill = (rows) => {
    found = new Map(rows.map((row) => [row.id, row]));
    const keep = select.value;
    const kept = keep ? select.querySelector(`option[value="${CSS.escape(keep)}"]`) : null;
    select.replaceChildren(html`<option value="">${emptyLabel}</option>`);
    if (kept && !rows.some((row) => row.id === keep)) select.append(kept);
    select.append(html`${rows.map((row) => html`<option value="${row.id}">${optionText(row)}</option>`)}`);
    select.value = keep;
    syncPressed();
  };

  /** @param {string} id */
  const choose = (id) => {
    if (!select.querySelector(`option[value="${CSS.escape(id)}"]`)) {
      const row = found.get(id);
      if (row) select.append(html`<option value="${row.id}">${optionText(row)}</option>`);
    }
    select.value = id;
    select.dispatchEvent(new Event('change', { bubbles: true }));
    syncPressed();
    const row = found.get(id);
    status.textContent = row ? `Selected ${optionText(row)}.` : 'Employee selected.';
  };

  /** @param {string} q */
  const search = async (q = input.value.trim()) => {
    const query = q.trim();
    const ticket = ++generation;
    if (query.length < minChars) {
      results.hidden = true;
      results.replaceChildren();
      status.textContent = query ? `Type at least ${minChars} character${minChars === 1 ? '' : 's'}.` : prompt;
      return;
    }
    status.textContent = 'Searching…';
    try {
      const response = await api.get('/employees', {
        query: { filter: { q: query, status: 'active' }, page: { size: pageSize } },
      });
      if (ticket !== generation) return;
      const rows = Array.isArray(response.data) ? response.data : [];
      fill(rows);
      results.replaceChildren(
        html`${rows.map(
          (row) =>
            html`<li class="search-results__item">
              <button type="button" class="search-result" data-employee-id="${row.id}">
                <span class="search-result__name">${row.display_name}</span>
                <span class="search-result__meta">${row.employee_no}</span>
              </button>
            </li>`,
        )}`,
      );
      results.hidden = rows.length === 0;
      syncPressed();
      status.textContent =
        rows.length === 0 ? 'No active employee matches.' : `${rows.length} found. Choose one below.`;
    } catch {
      if (ticket !== generation) return;
      results.hidden = true;
      results.replaceChildren();
      status.textContent = 'The search failed. Try again.';
    }
  };

  input.addEventListener('input', () => {
    generation += 1;
    clearTimeout(timer);
    timer = setTimeout(() => void search(), 250);
  });

  input.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !results.hidden) {
      event.stopPropagation();
      results.hidden = true;
      results.replaceChildren();
      return;
    }
    if (event.key === 'ArrowDown' && !results.hidden) {
      event.preventDefault();
      /** @type {HTMLButtonElement | null} */ (results.querySelector('button'))?.focus();
    }
  });

  results.addEventListener('click', (event) => {
    const button = /** @type {HTMLElement | null} */ (
      /** @type {HTMLElement} */ (event.target).closest('[data-employee-id]')
    );
    if (!button) return;
    choose(/** @type {string} */ (button.getAttribute('data-employee-id')));
  });

  results.addEventListener('keydown', (event) => {
    const buttons = /** @type {HTMLButtonElement[]} */ (Array.from(results.querySelectorAll('button')));
    const index = buttons.indexOf(/** @type {HTMLButtonElement} */ (document.activeElement));
    if (event.key === 'Escape') {
      event.preventDefault();
      results.hidden = true;
      results.replaceChildren();
      input.focus();
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      buttons[Math.min(index + 1, buttons.length - 1)]?.focus();
      return;
    }
    if (event.key === 'ArrowUp') {
      event.preventDefault();
      if (index <= 0) input.focus();
      else buttons[index - 1]?.focus();
    }
  });

  select.addEventListener('change', syncPressed);

  return { fill, search };
}
