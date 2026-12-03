// @ts-check
/**
 * /reports/payroll — payroll reports (spec 11 §3.2): released runs, a run's register, an employee's pay history,
 * monthly remittances and year-to-date totals. Government IDs are masked on screen; the remittance export offers
 * them in full only to users who may read them.
 */
import { html } from '../../core/html.js';
import '../../components/app-tabs.js';
import '../../styles/reports.css';
import { manilaToday, reportsDeps } from './deps.js';
import { renderWithParams } from './param-bar.js';
import { num, pageHead, peso } from './shared.js';

/** @param {string} key @param {string} label */
const money = (key, label) => ({ key, label, align: /** @type {const} */ ('end'), format: peso });
const ENTRIES = { key: 'entries', label: 'Entries', align: /** @type {const} */ ('end'), format: num };
const EMPLOYEE = [
  { key: 'employee_no', label: 'No.', sortable: true },
  { key: 'employee_name', label: 'Employee', sortable: true, card: /** @type {const} */ ('title') },
];
const IDS = 'employees.read_sensitive|employees.read_pay_ids';
const REMITTANCE_DEFAULTS = [
  'employee_id',
  'employee_no',
  'employee_name',
  'entries',
  'gross_centavos',
  'sss_centavos',
  'philhealth_centavos',
  'pagibig_centavos',
  'tax_centavos',
  'net_centavos',
  'sss_masked',
  'tin_masked',
  'philhealth_masked',
  'pagibig_masked',
];

/** @param {unknown} ids */
const maskedIds = (ids) => {
  const v = /** @type {Record<string, string | null>} */ (ids ?? {});
  return ['sss', 'tin', 'philhealth', 'pagibig']
    .map((k) => `${k === 'pagibig' ? 'Pag-IBIG' : k === 'philhealth' ? 'PhilHealth' : k.toUpperCase()} ${v[k] ?? '—'}`)
    .join(' · ');
};

export const TABS = ['Pay runs', 'Register', 'Employee history', 'Remittances', 'Year to date'];

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createPayrollReportsPage(getDeps = reportsDeps) {
  return {
    title: 'Payroll reports',
    permission: 'reports.payroll',
    async render(container) {
      const deps = getDeps();
      const today = (deps.today ?? manilaToday)();
      const year = today.slice(0, 4);
      const years = Array.from({ length: 6 }, (_, i) => String(Number(year) - i)).map(
        (y) => /** @type {[string, string]} */ ([y, y]),
      );
      container.replaceChildren(
        html`${pageHead('Payroll reports')}
          <app-tabs label="Payroll reports"
            >${TABS.map((t, i) => html`<section data-tab="${t}" data-index="${String(i)}"></section>`)}</app-tabs
          >`,
      );
      /** @param {number} i */
      const panel = (i) => /** @type {HTMLElement} */ (container.querySelector(`section[data-index="${i}"]`));

      /** Released runs of the last two years as [id, label] for the register. */
      const runChoices = async () => {
        const out = /** @type {Array<[string, string]>} */ ([]);
        for (const y of [year, String(Number(year) - 1)]) {
          try {
            const { data } = await deps.api.get('/reports/payroll/runs', {
              query: { year: y, page: { number: 1, size: 100 } },
            });
            for (const r of data ?? []) out.push([r.run_id, `${r.period_code}, paid ${r.pay_date}`]);
          } catch {
            // No runs that year, or not allowed: offer what we have.
          }
        }
        return out;
      };
      /** Employees paid this year or last, from the year-to-date report. */
      const employeeChoices = async () => {
        /** @type {Map<string, string>} */
        const seen = new Map();
        for (const y of [year, String(Number(year) - 1)]) {
          try {
            const { data } = await deps.api.get('/reports/payroll/ytd', {
              query: { year: y, page: { number: 1, size: 100 }, sort: 'employee_name' },
            });
            for (const r of data ?? []) seen.set(r.employee_id, `${r.employee_name} (${r.employee_no})`);
          } catch {
            // As above.
          }
        }
        return [...seen.entries()];
      };

      /** @type {Array<() => Promise<void>>} */
      const openers = [
        () =>
          renderWithParams(
            panel(0),
            deps,
            [{ name: 'year', label: 'Year', options: years, value: year }],
            (params) => ({
              title: 'Released pay runs',
              endpoint: '/reports/payroll/runs',
              ranged: false,
              params,
              columns: [
                { key: 'period_code', label: 'Period', card: 'title' },
                { key: 'pay_date', label: 'Pay date' },
                ENTRIES,
                money('gross_centavos', 'Gross'),
                money('total_deductions_centavos', 'Deductions'),
                money('net_centavos', 'Net'),
              ],
            }),
          ),
        async () => {
          const runs = await runChoices();
          await renderWithParams(
            panel(1),
            deps,
            [
              {
                name: 'run_id',
                label: 'Pay run',
                options: runs,
                value: runs[0]?.[0] ?? '',
                empty: 'No released pay runs yet.',
              },
            ],
            (params) => ({
              title: 'Pay run register',
              endpoint: '/reports/payroll/register',
              ranged: false,
              params,
              filters: [
                { name: 'department', label: 'Department' },
                { name: 'position', label: 'Position' },
              ],
              columns: [
                ...EMPLOYEE,
                { key: 'department_name', label: 'Department', sortable: true },
                { key: 'position_title', label: 'Position' },
                money('gross_centavos', 'Gross'),
                money('sss_centavos', 'SSS'),
                money('philhealth_centavos', 'PhilHealth'),
                money('pagibig_centavos', 'Pag-IBIG'),
                money('tax_centavos', 'Tax'),
                money('loans_centavos', 'Loans'),
                money('total_deductions_centavos', 'Deductions'),
                { ...money('net_centavos', 'Net'), sortable: true },
              ],
              exportKey: 'payroll.register',
            }),
          );
        },
        async () => {
          const employees = await employeeChoices();
          await renderWithParams(
            panel(2),
            deps,
            [
              {
                name: 'employee_id',
                label: 'Employee',
                options: employees,
                value: employees[0]?.[0] ?? '',
                empty: 'No one has been paid yet.',
              },
              { name: 'year', label: 'Year', options: years, value: year },
            ],
            (params) => ({
              title: 'Employee pay history',
              endpoint: '/reports/payroll/history',
              ranged: false,
              params,
              columns: [
                { key: 'period_code', label: 'Period', card: 'title' },
                { key: 'pay_date', label: 'Pay date' },
                money('gross_centavos', 'Gross'),
                money('total_deductions_centavos', 'Deductions'),
                money('tax_centavos', 'Tax'),
                money('net_centavos', 'Net'),
              ],
              exportKey: 'payroll.history',
            }),
          );
        },
        () =>
          renderWithParams(
            panel(3),
            deps,
            [{ name: 'month', label: 'Month', type: 'month', value: today.slice(0, 7) }],
            (params) => ({
              title: 'Remittances',
              endpoint: '/reports/payroll/remittances',
              ranged: false,
              params,
              columns: [
                ...EMPLOYEE,
                ENTRIES,
                money('gross_centavos', 'Gross'),
                money('sss_centavos', 'SSS (employee)'),
                money('philhealth_centavos', 'PhilHealth (employee)'),
                money('pagibig_centavos', 'Pag-IBIG (employee)'),
                money('tax_centavos', 'Tax withheld'),
                { key: 'government_ids', label: 'Government IDs (masked)', format: maskedIds },
              ],
              exportKey: 'payroll.remittances',
              exportOptions: {
                defaultColumns: REMITTANCE_DEFAULTS,
                sensitive: [
                  ['sss', 'SSS number in full', IDS],
                  ['tin', 'TIN in full', IDS],
                  ['philhealth', 'PhilHealth number in full', IDS],
                  ['pagibig', 'Pag-IBIG number in full', IDS],
                ],
              },
            }),
          ),
        () =>
          renderWithParams(
            panel(4),
            deps,
            [{ name: 'year', label: 'Year', options: years, value: year }],
            (params) => ({
              title: 'Year to date',
              endpoint: '/reports/payroll/ytd',
              ranged: false,
              params,
              columns: [
                ...EMPLOYEE,
                ENTRIES,
                { ...money('gross_centavos', 'Gross'), sortable: true },
                money('non_taxable_contributions_centavos', 'Non-taxable contributions'),
                money('taxable_centavos', 'Taxable'),
                money('tax_centavos', 'Tax withheld'),
              ],
              exportKey: 'payroll.ytd',
            }),
          ),
      ];
      /** @type {Set<number>} */
      const shown = new Set();
      /** @param {number} i */
      const open = async (i) => {
        if (shown.has(i) || !openers[i]) return;
        shown.add(i);
        await openers[i]();
      };
      container.querySelector('app-tabs')?.addEventListener('app-tab-change', (event) => {
        void open(/** @type {CustomEvent<{ index: number }>} */ (event).detail.index);
      });
      await open(0);
    },
  };
}

export default createPayrollReportsPage();
