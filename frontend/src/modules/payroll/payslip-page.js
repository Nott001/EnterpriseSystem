// @ts-check
/**
 * /payroll/payslips/:id — one payslip, print-optimized (spec 10 §4.2). Staff with payroll permissions see any
 * payslip; an employee sees only their own (the API answers 404 otherwise). "Print or save as PDF" uses the
 * browser's print dialog (ADR 034 item 10).
 */
import { html } from '../../core/html.js';
import '../../styles/payroll.css';
import { payrollDeps } from './deps.js';
import { payslipView } from './payslip-view.js';
import { errorText } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createPayslipPage(getDeps = payrollDeps) {
  return {
    title: 'Payslip',
    permission: 'payroll.prepare|payroll.approve|reports.payroll|self.payslips',
    async render(container, params = {}) {
      const deps = getDeps();
      container.replaceChildren(html`<p class="text-muted" role="status">Loading the payslip…</p>`);
      try {
        const payslip = (await deps.api.get(`/payroll/payslips/${String(params.id ?? '')}`)).data;
        const back = deps.session.can('payroll.prepare|payroll.approve') ? '/payroll' : '/me/payslips';
        container.replaceChildren(
          html`<div class="stack">
            <div class="btn-row no-print">
              <a class="btn btn--ghost" href="${back}">Back</a>
              <button type="button" class="btn btn--primary" data-print>Print or save as PDF</button>
            </div>
            ${payslipView(payslip)}
          </div>`,
        );
        container.querySelector('[data-print]')?.addEventListener('click', () => window.print());
      } catch (error) {
        container.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
      }
    },
  };
}

export default createPayslipPage();
