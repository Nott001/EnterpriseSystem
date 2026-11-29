// @ts-check
/**
 * Component gallery (development and e2e builds only; routes.js gates it behind
 * VITE_ENABLE_GALLERY=true). Shows every base component with synthetic data (ADR 016),
 * including a 60-character unbroken name for Review Focus 5.
 */
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';
import { confirm } from '../../components/app-confirm.js';
import { toast } from '../../components/app-toast.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import '../../components/app-money-input.js';
import '../../components/app-pagination.js';
import '../../components/app-tabs.js';

/** @typedef {import('../../components/app-data-table.js').Column} Column */
/** @typedef {{ page: number, size: number, sort: string }} Query */

export const LONG_NAME = 'Maximilianoalexandersantiagodelacruzbuenaventuramagsaysayjrx';

const NAMES = [
  LONG_NAME,
  'Ana Reyes',
  'Ben Cruz',
  'Carla Santos',
  'Dante Lim',
  'Elena Garcia',
  'Felix Ramos',
  'Gina Torres',
  'Hector Bautista',
  'Isabel Mendoza',
  'Jose Villanueva',
  'Karen Aquino',
  'Luis Navarro',
  'Maria Dizon',
  'Nestor Castillo',
  'Olivia Flores',
  'Paolo Gomez',
  'Queenie Rivera',
  'Ramon Salazar',
  'Sofia Tan',
  'Tomas Uy',
  'Ursula Vega',
  'Victor Yap',
  'Wena Zamora',
  'Xavier Ocampo',
];
const POSITIONS = ['Cashier', 'Supervisor', 'Stock clerk', 'Store manager', 'Bookkeeper'];
const STATUSES = /** @type {const} */ ([
  ['Active', 'tag--green'],
  ['Active', 'tag--green'],
  ['On leave', 'tag--amber'],
  ['Active', 'tag--green'],
  ['Inactive', 'tag--gray'],
]);

const EMPLOYEES = NAMES.map((name, i) => {
  const n = String(i + 1).padStart(4, '0');
  const rate = 1_500_000 + ((i * 37) % 25) * 50_000;
  return {
    id: `01JD0000000000000000GA${n}`,
    number: `EMP-${n}`,
    name,
    position: POSITIONS[i % POSITIONS.length],
    status: STATUSES[i % STATUSES.length][0],
    tone: STATUSES[i % STATUSES.length][1],
    rate_centavos: rate,
    hired_on: `202${i % 6}-${String((i % 12) + 1).padStart(2, '0')}-${String((i % 27) + 1).padStart(2, '0')}`,
  };
});

/** @param {number} centavos */
const money = (centavos) => formatCentavos(centavos);

// Only the first and the (pinned) last column sort: a sort button scrolled under the pinned
// column is partly covered, which axe reports as a target-size failure (see Task 11 report).
/** @type {Column[]} */
const EMPLOYEE_COLUMNS = [
  { key: 'name', label: 'Employee', sortable: true, card: 'title' },
  { key: 'number', label: 'ID', card: 'meta' },
  { key: 'position', label: 'Position', card: 'meta' },
  {
    key: 'status',
    label: 'Status',
    card: 'tag',
    format: (value, row) => html`<span class="${`tag ${row.tone}`}">${value}</span>`,
  },
  { key: 'rate_centavos', label: 'Basic rate', align: 'end', card: 'meta', format: money },
  { key: 'hired_on', label: 'Date hired', sortable: true, card: 'meta' },
];

// Payroll grid: dense numbers, so it keeps its columns and scrolls (ADR 010).
const PAY_KEYS = /** @type {const} */ ([
  ['basic', 'Basic pay'],
  ['overtime', 'Overtime'],
  ['holiday', 'Holiday pay'],
  ['night', 'Night differential'],
  ['rest_day', 'Rest day pay'],
  ['allowance', 'Allowance'],
  ['adjustment', 'Adjustments'],
  ['gross', 'Gross pay'],
  ['sss', 'SSS'],
  ['philhealth', 'PhilHealth'],
  ['pagibig', 'Pag-IBIG'],
  ['tax', 'Withholding tax'],
  ['loans', 'Loans'],
  ['cash_advance', 'Cash advance'],
  ['deductions', 'Total deductions'],
  ['net', 'Net pay'],
]);

const PAYROLL = EMPLOYEES.slice(1).map((e, i) => {
  const basic = Math.round(e.rate_centavos / 2);
  const overtime = (i % 4) * 25_000;
  const holiday = (i % 3) * 18_000;
  const night = (i % 5) * 6_500;
  const restDay = (i % 2) * 32_000;
  const allowance = 100_000;
  const adjustment = (i % 3) * 7_500;
  const gross = basic + overtime + holiday + night + restDay + allowance + adjustment;
  const sss = 45_000;
  const philhealth = 25_000;
  const pagibig = 20_000;
  const tax = Math.max(0, Math.round((gross - 1_041_700) / 5));
  const loans = (i % 2) * 50_000;
  const cashAdvance = (i % 4 === 0 ? 1 : 0) * 30_000;
  const deductions = sss + philhealth + pagibig + tax + loans + cashAdvance;
  return {
    id: e.id,
    name: e.name,
    branch: ['Main branch', 'North branch', 'South branch'][i % 3],
    days: 13 - (i % 3),
    basic,
    overtime,
    holiday,
    night,
    rest_day: restDay,
    allowance,
    adjustment,
    gross,
    sss,
    philhealth,
    pagibig,
    tax,
    loans,
    cash_advance: cashAdvance,
    deductions,
    net: gross - deductions,
  };
});

/** @type {Column[]} */
const PAYROLL_COLUMNS = [
  { key: 'name', label: 'Employee', sortable: true },
  { key: 'branch', label: 'Branch' },
  { key: 'days', label: 'Days', align: 'end' },
  ...PAY_KEYS.map(([key, label]) => /** @type {Column} */ ({ key, label, align: 'end', format: money })),
];

/** @type {Record<string, any>} */
const PAYROLL_TOTALS = { name: 'Total' };
for (const [key] of PAY_KEYS) {
  PAYROLL_TOTALS[key] = PAYROLL.reduce((sum, row) => sum + /** @type {number} */ (row[key]), 0);
}

/**
 * Stands in for the server: sorts and slices the synthetic rows.
 * @param {Record<string, any>[]} rows
 * @param {Query} query
 */
function serve(rows, { page, size, sort }) {
  const key = sort.replace(/^-/, '');
  const direction = sort.startsWith('-') ? -1 : 1;
  const sorted = key
    ? [...rows].sort((a, b) => {
        const x = a[key];
        const y = b[key];
        const order = typeof x === 'number' ? x - y : String(x).localeCompare(String(y));
        return order * direction;
      })
    : rows;
  return sorted.slice((page - 1) * size, page * size);
}

/**
 * Wires an <app-data-table> to the fake server.
 * @param {any} table
 * @param {Column[]} columns
 * @param {Record<string, any>[]} rows
 */
function connectTable(table, columns, rows) {
  /** @type {Query} */
  let query = { page: 1, size: 10, sort: '' };
  table.columns = columns;
  table.size = query.size;
  table.total = rows.length;
  table.rows = serve(rows, query);
  table.addEventListener('app-table-query', (/** @type {CustomEvent<Query>} */ event) => {
    query = event.detail;
    table.page = query.page;
    table.size = query.size;
    table.sort = query.sort;
    table.rows = serve(rows, query);
  });
}

/**
 * @param {string} title
 * @param {Node} body
 */
function section(title, body) {
  return html`<section class="card">
    <div class="card__head"><h2 class="card__title">${title}</h2></div>
    <div class="card__body">${body}</div>
  </section>`;
}

/** @type {import('../../core/router.js').Page} */
const galleryPage = {
  title: 'Component gallery',
  permission: null,
  render(container) {
    const fragment = html`<div class="page-head"><h1 class="page-head__title">Component gallery</h1></div>
      <div data-gallery>
        ${section(
          'Buttons',
          html`<div class="btn-row">
            <button type="button" class="btn btn--primary">Save changes</button>
            <button type="button" class="btn btn--secondary">Export list</button>
            <button type="button" class="btn btn--neutral">Cancel</button>
            <button type="button" class="btn btn--ghost">Clear filters</button>
            <button type="button" class="btn btn--danger">Delete record</button>
            <button type="button" class="btn btn--primary btn--icon" aria-label="Add employee">
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
            </button>
          </div>`,
        )}
        ${section(
          'Form fields',
          html`<form class="form-grid" novalidate data-demo-form>
            <app-form-field label="Full name" hint="As shown on a government ID." required>
              <input class="input" name="full_name" autocomplete="name" required />
            </app-form-field>
            <app-form-field label="Position">
              <select class="select" name="position">
                ${POSITIONS.map((p) => html`<option>${p}</option>`)}
              </select>
            </app-form-field>
            <app-form-field label="Find an employee" error="${`No employee named ${LONG_NAME} was found.`}">
              <input class="input" name="employee_search" value="${LONG_NAME}" />
            </app-form-field>
            <app-form-field label="Basic rate" hint="Monthly, in pesos.">
              <app-money-input name="basic_rate_centavos" value="1850000"></app-money-input>
            </app-form-field>
            <label class="check"><input type="checkbox" name="active" checked /> Active employee</label>
          </form>`,
        )}
        ${section(
          'Overlays',
          html`<div class="btn-row">
              <button type="button" class="btn btn--secondary" data-open-modal>Open modal</button>
              <button type="button" class="btn btn--danger-ghost" data-confirm>Delete sample record</button>
            </div>
            <div class="btn-row" data-toasts>
              <button type="button" class="btn btn--neutral" data-tone="info">Show info toast</button>
              <button type="button" class="btn btn--neutral" data-tone="success">Show success toast</button>
              <button type="button" class="btn btn--neutral" data-tone="warning">Show warning toast</button>
              <button type="button" class="btn btn--neutral" data-tone="danger">Show danger toast</button>
              <button type="button" class="btn btn--neutral" data-long-toast>Show long toast</button>
            </div>
            <app-modal heading="${LONG_NAME}" data-modal>
              <p>${`Review the details for ${LONG_NAME} before you save.`}</p>
              <app-form-field label="Nickname">
                <input class="input" name="nickname" value="Max" />
              </app-form-field>
              <div slot="footer">
                <button type="button" class="btn btn--neutral" data-modal-cancel>Cancel</button>
                <button type="button" class="btn btn--primary" data-modal-save>Save changes</button>
              </div>
            </app-modal>`,
        )}
        ${section(
          'Tabs',
          html`<app-tabs label="Employee sections">
            <section data-tab="Profile"><p>Name, contact details and emergency contact.</p></section>
            <section data-tab="Employment"><p>Position, branch, employment type and date hired.</p></section>
            <section data-tab="Payroll"><p>Pay basis, basic rate and government numbers.</p></section>
          </app-tabs>`,
        )}
        ${section('Pagination', html`<app-pagination page="3" size="25" total="240"></app-pagination>`)}
        ${section(
          'Table: cards on phones',
          html`<div class="btn-row">
              <button type="button" class="btn btn--neutral btn--sm" data-loading="on">Show loading state</button>
              <button type="button" class="btn btn--neutral btn--sm" data-loading="off">Show loaded state</button>
            </div>
            <app-data-table id="gallery-employees" caption="Employees" row-href="/employees/{id}"></app-data-table>`,
        )}
        ${section(
          'Table: scrolling grid',
          html`<app-data-table id="gallery-payroll" caption="Payroll entries" layout="scroll"></app-data-table>`,
        )}
        ${section(
          'Table: empty state',
          html`<app-data-table id="gallery-empty" caption="Leave requests"></app-data-table>`,
        )}
      </div>`;

    const stack = /** @type {HTMLElement} */ (fragment.querySelector('[data-gallery]'));
    stack.style.display = 'grid';
    stack.style.gap = 'var(--space-4)';

    // Custom elements upgrade once they are in the document; wire them up after that.
    container.replaceChildren(fragment);

    const modal = /** @type {any} */ (container.querySelector('[data-modal]'));
    container.querySelector('[data-open-modal]')?.addEventListener('click', () => modal.open());
    container.querySelector('[data-modal-cancel]')?.addEventListener('click', () => modal.close('cancel'));
    container.querySelector('[data-modal-save]')?.addEventListener('click', () => {
      modal.close('save');
      toast.show({ message: 'Changes saved', tone: 'success' });
    });

    container.querySelector('[data-confirm]')?.addEventListener('click', async () => {
      const yes = await confirm({
        title: 'Delete this record?',
        body: 'This removes the sample record from the gallery. Nothing is saved.',
        confirmLabel: 'Delete record',
        danger: true,
      });
      toast.show({ message: yes ? 'Deleted the record' : 'Kept the record', tone: yes ? 'success' : 'info' });
    });

    container.querySelector('[data-toasts]')?.addEventListener('click', (event) => {
      const button = event.target instanceof Element ? event.target.closest('button') : null;
      if (!button) return;
      if (button.hasAttribute('data-long-toast')) {
        toast.show({ message: `Saved the profile of ${LONG_NAME}`, tone: 'success', timeout: 0 });
        return;
      }
      const tone = /** @type {any} */ (button.getAttribute('data-tone'));
      toast.show({ message: `This is a ${tone} message.`, tone });
    });

    const employees = /** @type {any} */ (container.querySelector('#gallery-employees'));
    connectTable(employees, EMPLOYEE_COLUMNS, EMPLOYEES);
    for (const button of container.querySelectorAll('[data-loading]')) {
      button.addEventListener('click', () => {
        employees.loading = button.getAttribute('data-loading') === 'on';
      });
    }

    const payroll = /** @type {any} */ (container.querySelector('#gallery-payroll'));
    connectTable(payroll, PAYROLL_COLUMNS, PAYROLL);
    payroll.footer = PAYROLL_TOTALS;

    const empty = /** @type {any} */ (container.querySelector('#gallery-empty'));
    empty.columns = EMPLOYEE_COLUMNS;
    empty.rows = [];
  },
  destroy() {
    for (const item of document.querySelectorAll('app-toast .toast')) item.remove();
  },
};

export default galleryPage;
