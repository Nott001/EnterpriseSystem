// @ts-check
/**
 * /payroll/rule-sets — every rule set version (spec 10 §4.3): code and version, name, status, periods per year,
 * effective date and whether a run uses it. Opening one shows its tables; managers clone and edit drafts there.
 */
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../styles/payroll.css';
import { payrollDeps } from './deps.js';
import { RULE_SET_STATUS, dateText, errorText, formAlert, pageHead, showAlert, statusTag } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createRuleSetsPage(getDeps = payrollDeps) {
  return {
    title: 'Rule sets',
    permission: 'payroll.rules.manage|reports.payroll|payroll.prepare|payroll.approve',
    async render(container) {
      const deps = getDeps();
      const fragment = html`${pageHead('Rule sets')}
        <p class="text-muted">
          Contribution and tax rules, versioned. A new run uses the active rule set for its payroll group with the
          latest effective date on or before the period end. To change rules, open one and clone it to a draft.
        </p>
        ${formAlert()}
        <app-data-table caption="Rule sets" caption-hidden></app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      table.columns = [
        {
          key: 'code',
          label: 'Rule set',
          card: 'title',
          format: (code, r) => html`<a href="/payroll/rule-sets/${r.id}">${code} v${String(r.version)}</a>`,
        },
        { key: 'status', label: 'Status', card: 'tag', format: (s) => statusTag(RULE_SET_STATUS, s) },
        { key: 'name', label: 'Name' },
        { key: 'periods_per_year', label: 'Periods a year', align: 'end' },
        { key: 'effective_from', label: 'Effective from', format: (d) => (d ? dateText(d) : '—') },
        { key: 'in_use', label: 'Used by a run', format: (u) => (u ? 'Yes' : 'No') },
      ];
      table.loading = true;
      container.replaceChildren(fragment);
      try {
        const rows = (await deps.api.get('/payroll/rule-sets')).data ?? [];
        table.rows = rows;
        table.total = rows.length;
        table.loading = false;
      } catch (error) {
        table.rows = [];
        table.loading = false;
        showAlert(alert, errorText(error));
      }
    },
  };
}

export default createRuleSetsPage();
