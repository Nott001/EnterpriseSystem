// @ts-check
/**
 * /people/employees — the employee list (spec 07 §4).
 *
 * - With `employees.read`: photo, number, name, department, position, status, date hired and an
 *   account flag; search, filters and sort; cards below 720px (ADR 010).
 * - With only `employees.read_directory` (IT Admin): number and name, no filters, no links.
 * - "Add employee" needs `employees.manage`; "Export CSV" needs `reports.employees`.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import '../../styles/people.css';
import { peopleDeps } from './deps.js';
import { openExportDialog } from './export-dialog.js';
import { startViewAs } from '../view-as/view-as.js';
import { accountIcon, EMPLOYMENT_STATUS, employeeStatusTag, errorText, showAlert } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPeopleDeps} GetPeopleDeps */
/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-data-table.js').Column} Column */

/** The fields a caller may reveal (mirrors the API's reveal sets, ADR 028 item 3). */
const PAY_IDS = ['sss', 'tin', 'philhealth', 'pagibig', 'bank_account'];
const ALL_SENSITIVE = [
  'birthdate',
  'civil_status',
  'dependents',
  'mobile',
  'personal_email',
  'street',
  'barangay',
  ...PAY_IDS,
  'emergency_name',
  'emergency_relationship',
  'emergency_phone',
  'education_attainment',
  'education_school',
  'education_year',
];

/** @param {PeopleDeps['session']} session */
export function revealableFor(session) {
  if (session.can('employees.read_sensitive')) return ALL_SENSITIVE;
  return session.can('employees.read_pay_ids') ? PAY_IDS : [];
}

/** @param {{ id: string, has_photo?: boolean, display_name: string }} row */
function photoCell(row) {
  if (!row.has_photo) {
    return html`<span class="avatar avatar--sm" aria-hidden="true"
      ><svg class="i" focusable="false"><use href="/icons.svg#i-user"></use></svg
    ></span>`;
  }
  return html`<img
    class="avatar avatar--sm"
    src="/api/v1/employees/${row.id}/photo?size=thumb"
    alt=""
    width="32"
    height="32"
    loading="lazy"
  />`;
}

/** @type {Column[]} */
const FULL_COLUMNS = [
  { key: 'has_photo', label: 'Photo', format: (_v, row) => photoCell(/** @type {any} */ (row)), card: 'hidden' },
  { key: 'employee_no', label: 'Employee no.', sortable: true },
  { key: 'display_name', label: 'Name', card: 'title' },
  { key: 'department', label: 'Department', format: (d) => d?.name ?? '' },
  { key: 'position', label: 'Position', format: (p) => p?.title ?? '' },
  { key: 'status', label: 'Status', format: (s) => employeeStatusTag(s), card: 'tag' },
  { key: 'date_hired', label: 'Date hired', sortable: true },
  { key: 'has_account', label: 'Account', format: (a) => accountIcon(Boolean(a)) },
];

/** "View as" (ADR 040 item 6): one button per employee with an active account; the server refuses admins. */
const VIEW_AS_COLUMN = /** @type {Column} */ ({
  key: 'account_user_id',
  label: 'View as',
  card: 'action',
  format: (id, row) =>
    typeof id === 'string' && id
      ? html`<button
          type="button"
          class="btn btn--ghost btn--sm"
          data-view-as="${id}"
          aria-label="${`View as ${String(row.display_name ?? '')}`}"
        >
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-eye"></use></svg>
          <span>View as</span>
        </button>`
      : '',
});

/** @type {Column[]} */
const DIRECTORY_COLUMNS = [
  { key: 'employee_no', label: 'Employee no.', sortable: true },
  { key: 'display_name', label: 'Name', card: 'title' },
];

/**
 * @param {GetPeopleDeps} [getDeps]
 * @returns {Page}
 */
export function createEmployeeListPage(getDeps = peopleDeps) {
  let generation = 0;

  return {
    title: 'Employees',
    permission: 'employees.read|employees.read_directory',
    async render(container) {
      const deps = getDeps();
      const full = deps.session.can('employees.read');
      const canExport = full && deps.session.can('reports.employees');
      const govSearch = full && revealableFor(deps.session).some((f) => f === 'sss' || f === 'tin');
      /** @type {Record<'q' | 'status' | 'department' | 'employment_status' | 'position' | 'city' | 'province' | 'gov_id' | 'sort', string> & { page: number, size: number }} */
      const state = {
        q: '',
        status: 'active',
        department: '',
        employment_status: '',
        position: '',
        city: '',
        province: '',
        gov_id: '',
        sort: 'surname',
        page: 1,
        size: 25,
      };
      if (!full) state.status = '';

      const fragment = html`<div class="page-head">
          <h1 class="page-head__title">Employees</h1>
          <div class="page-head__actions">
            ${
              canExport
                ? html`<button type="button" class="btn btn--neutral" data-export>
                    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-download"></use></svg>
                    <span>Export CSV</span>
                  </button>`
                : null
            }
            ${
              deps.session.can('employees.manage')
                ? html`<a class="btn btn--primary" href="/people/employees/new">
                    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-user-plus"></use></svg>
                    <span>Add employee</span>
                  </a>`
                : null
            }
          </div>
        </div>
        <div class="toolbar">
          <form class="input-group toolbar__search" role="search" data-search>
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-search"></use></svg>
            <label class="visually-hidden" for="employees-search">Search employees</label>
            <input
              class="input"
              type="search"
              id="employees-search"
              name="q"
              placeholder="Surname, first name or employee no."
              autocomplete="off"
              maxlength="100"
            />
          </form>
          ${
            full
              ? html`<label class="visually-hidden" for="employees-status">Status</label>
                  <select class="select toolbar__filter" id="employees-status" name="status">
                    <option value="active">Active</option>
                    <option value="separated">Separated</option>
                    <option value="">All statuses</option>
                  </select>
                  <label class="visually-hidden" for="employees-department">Department</label>
                  <select class="select toolbar__filter" id="employees-department" name="department">
                    <option value="">All departments</option>
                  </select>
                  <label class="visually-hidden" for="employees-employment">Employment status</label>
                  <select class="select toolbar__filter" id="employees-employment" name="employment_status">
                    <option value="">All employment types</option>
                    ${Object.entries(EMPLOYMENT_STATUS).map(([value, label]) => html`<option value="${value}">${label}</option>`)}
                  </select>`
              : null
          }
        </div>
        ${
          full
            ? html`<details class="filters-more">
                <summary class="btn btn--ghost">More filters</summary>
                <form class="filters-more__form" data-more-filters novalidate>
                  <app-form-field label="Position">
                    <select class="select" name="position">
                      <option value="">All positions</option>
                    </select>
                  </app-form-field>
                  <app-form-field label="City or municipality">
                    <input class="input" name="city" autocomplete="off" maxlength="100" />
                  </app-form-field>
                  <app-form-field label="Province">
                    <input class="input" name="province" autocomplete="off" maxlength="100" />
                  </app-form-field>
                  ${
                    govSearch
                      ? html`<app-form-field label="SSS number or TIN" hint="Exact match on the full number.">
                          <input class="input" name="gov_id" autocomplete="off" inputmode="numeric" maxlength="20" />
                        </app-form-field>`
                      : null
                  }
                  <div class="btn-row">
                    <button type="submit" class="btn btn--primary">Apply filters</button>
                    <button type="reset" class="btn btn--neutral">Clear</button>
                  </div>
                </form>
              </details>`
            : null
        }
        <div class="alert alert--danger" role="alert" tabindex="-1" data-form-alert hidden>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
          <span data-form-alert-text></span>
        </div>
        <app-data-table caption="Employees" caption-hidden>
          <div slot="empty" class="empty">
            <div class="empty__icon">
              <svg class="i i--xl" aria-hidden="true" focusable="false"><use href="/icons.svg#i-users"></use></svg>
            </div>
            <p class="empty__title">No employees match these filters</p>
          </div>
        </app-data-table>`;

      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      if (full) table.setAttribute('row-href', '/people/employees/{id}');
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const search = /** @type {HTMLFormElement} */ (fragment.querySelector('[data-search]'));
      const canViewAs = full && deps.session.can('users.view_as');
      table.columns = full ? (canViewAs ? [...FULL_COLUMNS, VIEW_AS_COLUMN] : FULL_COLUMNS) : DIRECTORY_COLUMNS;
      if (canViewAs) {
        table.addEventListener('click', async (event) => {
          const button = /** @type {HTMLElement} */ (event.target)?.closest?.('[data-view-as]');
          if (!(button instanceof HTMLButtonElement)) return;
          event.preventDefault();
          button.disabled = true;
          try {
            await startViewAs(deps.api, String(button.dataset.viewAs), deps.reloadTo);
          } catch (error) {
            button.disabled = false;
            showAlert(alert, errorText(error));
          }
        });
      }
      table.sort = state.sort;
      table.loading = true;
      container.replaceChildren(fragment);

      const filters = () => ({
        q: state.q || undefined,
        status: state.status || undefined,
        department: state.department || undefined,
        employment_status: state.employment_status || undefined,
        position: state.position || undefined,
        city: state.city || undefined,
        province: state.province || undefined,
        gov_id: state.gov_id || undefined,
      });

      const load = async () => {
        const ticket = ++generation;
        table.loading = true;
        showAlert(alert, '');
        try {
          const result = await deps.api.get('/employees', {
            query: { filter: filters(), sort: state.sort, page: { number: state.page, size: state.size } },
          });
          if (ticket !== generation) return;
          const page = result.meta?.page ?? {};
          const rows = Array.isArray(result.data) ? result.data : [];
          table.rows = rows;
          table.total = Number.isSafeInteger(page.total) ? page.total : rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
          announce(`${table.total} ${table.total === 1 ? 'employee' : 'employees'} found.`);
        } catch (error) {
          if (ticket !== generation) return;
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };

      search.addEventListener('submit', (event) => {
        event.preventDefault();
        state.q = String(new FormData(search).get('q') ?? '').trim();
        state.page = 1;
        void load();
      });
      for (const name of /** @type {const} */ (['status', 'department', 'employment_status'])) {
        const select = /** @type {HTMLSelectElement | null} */ (container.querySelector(`select[name="${name}"]`));
        select?.addEventListener('change', () => {
          state[name] = select.value;
          state.page = 1;
          void load();
        });
      }
      const more = /** @type {HTMLFormElement | null} */ (container.querySelector('[data-more-filters]'));
      const readMore = () => {
        if (!more) return;
        const data = new FormData(more);
        for (const key of /** @type {const} */ (['position', 'city', 'province', 'gov_id'])) {
          state[key] = String(data.get(key) ?? '').trim();
        }
        state.page = 1;
        void load();
      };
      more?.addEventListener('submit', (event) => {
        event.preventDefault();
        readMore();
      });
      more?.addEventListener('reset', () => setTimeout(readMore, 0));
      table.addEventListener('app-table-query', (event) => {
        const { page, size, sort } = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event)
          .detail;
        Object.assign(state, { page, size, sort: sort || 'surname' });
        void load();
      });
      container.querySelector('[data-export]')?.addEventListener('click', () => {
        void openExportDialog({ deps, filters: filters(), revealable: revealableFor(deps.session) });
      });

      const department = /** @type {HTMLSelectElement | null} */ (container.querySelector('select[name="department"]'));
      const position = /** @type {HTMLSelectElement | null} */ (container.querySelector('select[name="position"]'));
      await Promise.all([
        department ? loadOptions(deps, '/departments', department, (d) => d.name) : null,
        position ? loadOptions(deps, '/positions', position, (p) => p.title) : null,
        load(),
      ]);
    },
    destroy() {
      generation++;
    },
  };
}

/**
 * Fills a filter select from a list endpoint; on failure it stays at "All …" and the list still works.
 * @param {PeopleDeps} deps
 * @param {string} path
 * @param {HTMLSelectElement} select
 * @param {(row: any) => string} label
 */
async function loadOptions(deps, path, select, label) {
  try {
    const result = await deps.api.get(path);
    const rows = Array.isArray(result.data) ? result.data : [];
    select.append(
      html`${rows.map((r) => html`<option value="${r.id}">${label(r)}${r.active ? '' : ' (inactive)'}</option>`)}`,
    );
  } catch {
    // Keep "All …".
  }
}

export default createEmployeeListPage();
