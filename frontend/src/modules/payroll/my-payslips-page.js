// @ts-check
/**
 * /me/payslips — the signed-in employee's released payslips, newest first (spec 10 §4.5, AC-03). An account with
 * no linked employee sees an explanation and nothing else.
 */
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../styles/payroll.css';
import { payrollDeps } from './deps.js';
import { dateText, errorText, formAlert, pageHead, peso, showAlert } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createMyPayslipsPage(getDeps = payrollDeps) {
  return {
    title: 'My payslips',
    permission: 'self.payslips',
    async render(container) {
      const deps = getDeps();
      const fragment = html`${pageHead('My payslips')} ${formAlert()}
        <div data-body>
          <app-data-table caption="My payslips" caption-hidden>
            <p slot="empty" class="text-muted">No payslips yet. They appear here once a pay run is released.</p>
          </app-data-table>
        </div>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const body = /** @type {HTMLElement} */ (fragment.querySelector('[data-body]'));
      table.columns = [
        {
          key: 'period',
          label: 'Period',
          card: 'title',
          format: (p, r) => html`<a href="/payroll/payslips/${r.id}">${p.code}</a>`,
        },
        { key: 'pay_date', label: 'Pay date', format: (_v, r) => dateText(r.period.pay_date) },
        { key: 'gross_centavos', label: 'Gross', align: 'end', format: (v) => peso(v) },
        { key: 'total_deductions_centavos', label: 'Deductions', align: 'end', format: (v) => peso(v) },
        { key: 'net_centavos', label: 'Net pay', align: 'end', format: (v) => peso(v) },
        { key: 'payslip_no', label: 'Payslip no.' },
      ];
      table.loading = true;
      container.replaceChildren(fragment);
      try {
        const result = await deps.api.get('/me/payslips');
        if (result.meta?.linked === false) {
          body.replaceChildren(
            html`<p class="alert alert--info">
              Your account isn't linked to an employee record, so there are no payslips to show. Ask HR to link it.
            </p>`,
          );
          return;
        }
        table.rows = result.data ?? [];
        table.total = table.rows.length;
        table.loading = false;
      } catch (error) {
        table.rows = [];
        table.loading = false;
        showAlert(alert, errorText(error));
      }
    },
  };
}

export default createMyPayslipsPage();
