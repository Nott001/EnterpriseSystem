// @ts-check
/**
 * /reports/employees — employee reports (spec 11 §3.3): the employee list (no government IDs) and headcount by
 * department with hires and separations, charted over the range.
 */
import { html } from '../../core/html.js';
import '../../components/app-tabs.js';
import '../../styles/reports.css';
import { reportsDeps } from './deps.js';
import { renderReport } from './report-scaffold.js';
import { num, pageHead } from './shared.js';
import { lineChart } from './svg-chart.js';

/** @param {string} key @param {string} label */
const count = (key, label) => ({ key, label, align: /** @type {const} */ ('end'), format: num });

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createEmployeeReportsPage(getDeps = reportsDeps) {
  return {
    title: 'Employee reports',
    permission: 'reports.employees',
    async render(container) {
      const deps = getDeps();
      container.replaceChildren(
        html`${pageHead('Employee reports')}
          <app-tabs label="Employee reports">
            <section data-tab="Headcount" data-panel="headcount"></section>
            <section data-tab="Employee list" data-panel="list"></section>
          </app-tabs>`,
      );
      /** @param {string} name */
      const panel = (name) => /** @type {HTMLElement} */ (container.querySelector(`[data-panel="${name}"]`));
      /** @type {Array<[string, string]>} */
      let departments = [];

      await renderReport(panel('headcount'), deps, {
        title: 'Headcount by department',
        endpoint: '/reports/employees/headcount',
        defaultPreset: 'this_month',
        columns: [
          { key: 'department', label: 'Department', card: 'title' },
          count('headcount_start', 'At start'),
          count('headcount_end', 'At end'),
          count('hires', 'Hires'),
          count('separations', 'Separations'),
        ],
        chart: (_rows, meta) =>
          Array.isArray(meta.series) && meta.series.length > 1
            ? lineChart(
                meta.series.map((/** @type {any} */ p) => ({ label: p.date, value: p.headcount })),
                { label: 'Headcount per day', format: (v) => num(v) },
              )
            : null,
        exportKey: 'employees.headcount',
        onData: (rows) => {
          departments = rows.map((r) => /** @type {[string, string]} */ ([r.department_id, r.department]));
        },
      });

      let listShown = false;
      container.querySelector('app-tabs')?.addEventListener('app-tab-change', (event) => {
        if (/** @type {CustomEvent<{ index: number }>} */ (event).detail.index !== 1 || listShown) return;
        listShown = true;
        void renderReport(panel('list'), deps, {
          title: 'Employee list',
          endpoint: '/reports/employees/list',
          ranged: false,
          filters: [
            { name: 'q', label: 'Name or number' },
            { name: 'department', label: 'Department', options: departments },
            {
              name: 'status',
              label: 'Status',
              options: [
                ['active', 'Active'],
                ['separated', 'Separated'],
              ],
            },
            {
              name: 'employment_status',
              label: 'Employment',
              options: [
                ['regular', 'Regular'],
                ['probationary', 'Probationary'],
                ['contractual', 'Contractual'],
                ['part_time', 'Part-time'],
                ['project', 'Project'],
              ],
            },
            { name: 'city', label: 'City' },
          ],
          columns: [
            { key: 'employee_no', label: 'No.', sortable: true },
            { key: 'display_name', label: 'Name', card: 'title' },
            { key: 'department', label: 'Department' },
            { key: 'position', label: 'Position' },
            { key: 'employment_status', label: 'Employment' },
            { key: 'date_hired', label: 'Hired', sortable: true },
            { key: 'account_linked', label: 'Has sign-in', format: (v) => (v ? 'Yes' : 'No') },
          ],
          exportKey: 'employees.list',
        });
      });
    },
  };
}

export default createEmployeeReportsPage();
