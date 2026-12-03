// @ts-check
/**
 * /reports — the reports hub (spec 11 §4): one card per report area the user may open.
 */
import { html } from '../../core/html.js';
import '../../styles/reports.css';
import { ANY_REPORT } from './register.js';
import { reportsDeps } from './deps.js';
import { icon, pageHead } from './shared.js';

const AREAS = [
  [
    '/reports/sales',
    'reports.sales',
    'i-cart',
    'Sales',
    'Daily sales, products, cashiers, discounts, payments, voids and refunds, readings and the busy-hours heatmap.',
  ],
  [
    '/reports/employees',
    'reports.employees',
    'i-users',
    'Employees',
    'The employee list and headcount by department, with hires and separations.',
  ],
  [
    '/reports/payroll',
    'reports.payroll',
    'i-wallet',
    'Payroll',
    'Pay run registers, employee pay history, monthly remittances and year-to-date totals.',
  ],
  [
    '/reports/access-reviews',
    'audit.read',
    'i-shield',
    'Access reviews',
    'Review who can sign in and what they can do, and sign off the result.',
  ],
  [
    '/reports/exports',
    ANY_REPORT,
    'i-download',
    'My exports',
    'CSV files and print views you have requested in the last 24 hours.',
  ],
];

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createReportsHub(getDeps = reportsDeps) {
  return {
    title: 'Reports',
    permission: ANY_REPORT,
    async render(container) {
      const { session } = getDeps();
      const areas = AREAS.filter(([, permission]) => session.can(permission));
      container.replaceChildren(
        html`${pageHead('Reports')}
          <ul class="report-hub" role="list">
            ${areas.map(
              ([href, , iconId, title, text]) =>
                html`<li class="card report-hub__card">
                  <a class="report-hub__link" href="${href}">${icon(iconId)}<span>${title}</span></a>
                  <p class="text-muted">${text}</p>
                </li>`,
            )}
          </ul>`,
      );
    },
  };
}

export default createReportsHub();
