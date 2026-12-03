// @ts-check
/**
 * /reports/exports/:id/print — the print view of a print export (spec 11 §3.5, ADR 035 item 14): the rows in a
 * plain table, A4 landscape (styles/print.css), with a watermark naming who exported it and when. "Print" opens
 * the browser's print dialog, where the user can save a PDF.
 */
import { html } from '../../core/html.js';
import '../../styles/reports.css';
import { reportsDeps } from './deps.js';
import { errorText, icon, manilaTime } from './shared.js';

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @param {{ print?: () => void }} [options]
 * @returns {import('../../core/router.js').Page}
 */
export function createPrintView(getDeps = reportsDeps, { print = () => window.print() } = {}) {
  return {
    title: 'Print view',
    async render(container, params = {}) {
      const deps = getDeps();
      try {
        const { data } = await deps.api.get(`/reports/exports/${params.id}/rows`);
        const mark = `Confidential. Exported by ${data.exported_by} on ${manilaTime(data.exported_at)} (Manila).`;
        container.replaceChildren(
          html`<div class="page-head no-print">
              <h1 class="page-head__title">Print: ${data.report}</h1>
              <div class="page-head__actions">
                <button type="button" class="btn btn--primary" data-print>
                  ${icon('i-receipt')}<span>Print</span>
                </button>
              </div>
            </div>
            <section class="print-report" aria-labelledby="print-title">
              <h2 id="print-title" class="print-report__title">${data.report}</h2>
              <p class="print-report__mark" data-watermark>${mark}</p>
              <div class="table-wrap" role="region" aria-labelledby="print-title" tabindex="0">
                <table class="table print-report__table">
                  <thead>
                    <tr>
                      ${data.columns.map((/** @type {string} */ c) => html`<th scope="col">${c}</th>`)}
                    </tr>
                  </thead>
                  <tbody>
                    ${data.rows.map(
                      (/** @type {string[]} */ r) =>
                        html`<tr>
                          ${r.map((cell) => html`<td>${cell}</td>`)}
                        </tr>`,
                    )}
                  </tbody>
                </table>
              </div>
              <p class="print-report__footer">${mark} ${data.rows.length.toLocaleString('en-US')} rows.</p>
            </section>`,
        );
        container.querySelector('[data-print]')?.addEventListener('click', () => print());
      } catch (error) {
        container.replaceChildren(
          html`<div class="page-head"><h1 class="page-head__title">Print view</h1></div>
            <div class="alert alert--danger" role="alert">
              ${errorText(error)} Print views are kept for 24 hours; request the report again from its page.
            </div>`,
        );
      }
    },
  };
}

export default createPrintView();
