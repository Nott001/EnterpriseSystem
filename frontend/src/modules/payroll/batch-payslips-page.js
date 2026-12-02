// @ts-check
/**
 * /payroll/runs/:id/payslips — every payslip of a released run, for batch printing (spec 10 §4.1 "Print payslips").
 * On paper two payslips share an A4 sheet (half-A4 each). Payslips load a few at a time.
 */
import { html } from '../../core/html.js';
import '../../styles/payroll.css';
import { payrollDeps } from './deps.js';
import { payslipView } from './payslip-view.js';
import { errorText, fetchAll, pageHead } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */

const PARALLEL = 4;

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createBatchPayslipsPage(getDeps = payrollDeps) {
  return {
    title: 'Print payslips',
    permission: 'payroll.prepare|payroll.approve',
    async render(container, params = {}) {
      const deps = getDeps();
      const id = String(params.id ?? '');
      const status = html`<p class="text-muted" role="status" data-status>Loading payslips…</p>`;
      container.replaceChildren(status);
      const note = /** @type {HTMLElement} */ (container.querySelector('[data-status]'));
      try {
        const entries = await fetchAll(deps.api, `/payroll/runs/${id}`, {}, (r) => ({
          data: r.data?.entries?.data ?? [],
          total: r.data?.entries?.meta?.page?.total ?? 0,
        }));
        const ids = entries.map((e) => e.payslip_id).filter(Boolean);
        if (ids.length === 0) {
          note.textContent = 'This run has no payslips yet. They are published when the run is released.';
          return;
        }
        /** @type {any[]} */
        const payslips = new Array(ids.length);
        let next = 0;
        const worker = async () => {
          while (next < ids.length) {
            const i = next++;
            payslips[i] = (await deps.api.get(`/payroll/payslips/${ids[i]}`)).data;
          }
        };
        await Promise.all(Array.from({ length: Math.min(PARALLEL, ids.length) }, worker));
        container.replaceChildren(
          html`<div class="stack">
            <div class="no-print">
              ${pageHead(
                `Payslips for ${payslips[0].period.code}`,
                html`<a class="btn btn--ghost" href="/payroll/runs/${id}">Back to the run</a>
                  <button type="button" class="btn btn--primary" data-print>Print all</button>`,
              )}
              <p class="text-muted">${`${payslips.length} payslips. They print two to an A4 sheet.`}</p>
            </div>
            <div class="payslip-batch">${payslips.map((p) => payslipView(p, { headingLevel: 2 }))}</div>
          </div>`,
        );
        container.querySelector('[data-print]')?.addEventListener('click', () => window.print());
      } catch (error) {
        container.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
      }
    },
  };
}

export default createBatchPayslipsPage();
