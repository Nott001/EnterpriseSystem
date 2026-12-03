// @ts-check
/**
 * Spec 11 dashboard widgets (§5, ADR 035 item 19): Today's sales, Top products, Payroll status, Headcount and
 * Pending actions. The server sends only the widgets the user may see, with sales limited to their terminals.
 * Money uses the regional `formatMoney`.
 */
import { html } from '../../core/html.js';
import { formatMoney } from '../../core/regional.js';
import { count, fact, icon, regionalOf, statusTag } from '../dashboard/widget-session.js';

/** @typedef {import('../dashboard/widget-session.js').WidgetSession} WidgetSession */
/** @typedef {import('../../core/widget-registry.js').WidgetRenderer} WidgetRenderer */

/** @type {Record<string, string>} */
const PENDING = {
  pay_runs_to_approve: 'Pay runs waiting for your approval',
  access_review_due: 'An access review is due',
  long_open_shifts: 'Shifts open for more than 12 hours',
  breach_npc_deadline: 'Breaches waiting for NPC notification',
  dsars_overdue: 'Data subject requests past their due date',
  dsars_due_soon: 'Data subject requests due within 3 days',
  retention_failures: 'Retention categories that failed last night',
};

/** @type {Record<string, string>} */
const GROUPS = { SEMI_MONTHLY: 'Semi-monthly', MONTHLY: 'Monthly' };

/** @param {any} data */
const obj = (data) => (data && typeof data === 'object' ? data : {});

/** @param {WidgetSession} session */
const money = (session) => (/** @type {unknown} */ v) =>
  typeof v === 'number' ? formatMoney(v, regionalOf(session)) : '—';

/** @param {string} href @param {string} label */
const link = (href, label) =>
  html`<p class="dash-actions">
    <a class="dash-link" href="${href}">${icon('i-book')}<span>${label}</span></a>
  </p>`;

/** @param {WidgetSession} session @returns {WidgetRenderer} */
export function createTodaySalesWidget(session) {
  return {
    title: "Today's sales",
    render(data) {
      const d = obj(data);
      const peso = money(session);
      const lastWeek = typeof d.last_week_net_centavos === 'number' ? d.last_week_net_centavos : null;
      const delta = lastWeek !== null && typeof d.net_centavos === 'number' ? d.net_centavos - lastWeek : null;
      return html`<dl class="dash-facts">
          ${fact('Net sales', html`<span class="dash-num" data-net>${peso(d.net_centavos)}</span>`)}
          ${fact('Sales', html`<span class="dash-num">${count(d.sale_count)}</span>`)}
          ${fact('Average ticket', peso(d.avg_ticket_centavos))}
          ${fact(
            'Same day last week',
            html`${peso(lastWeek)}${
              delta === null
                ? null
                : html` <span class="dash-muted">(${delta >= 0 ? 'up' : 'down'} ${peso(Math.abs(delta))})</span>`
            }`,
          )}
          ${fact('Open shifts', count(d.open_shifts))}
        </dl>
        ${session.can('reports.sales') ? link('/reports/sales', 'Open sales reports') : null}`;
    },
  };
}

/** @param {WidgetSession} session @returns {WidgetRenderer} */
export function createTopProductsWidget(session) {
  return {
    title: 'Top products, last 7 days',
    render(data) {
      const d = obj(data);
      const items = Array.isArray(d.items) ? d.items : [];
      const peso = money(session);
      return items.length === 0
        ? html`<p class="dash-muted">No sales in the last 7 days.</p>`
        : html`<ol class="dash-list" data-top-products>
            ${items.map(
              (/** @type {any} */ i) =>
                html`<li>
                  <span>${String(i.name ?? '')}</span>
                  <span class="dash-muted">${count(i.qty)} sold · ${peso(i.net_centavos)}</span>
                </li>`,
            )}
          </ol>`;
    },
  };
}

/** @param {WidgetSession} session @returns {WidgetRenderer} */
export function createPayrollStatusWidget(session) {
  return {
    title: 'Payroll',
    render(data) {
      const d = obj(data);
      const runs = Array.isArray(d.runs) ? d.runs : [];
      const peso = money(session);
      return html`<dl class="dash-facts">
          ${runs.length === 0 ? fact('Current period', 'No run yet') : null}
          ${runs.map((/** @type {any} */ r) =>
            fact(
              `${GROUPS[r.payroll_group] ?? r.payroll_group} ${String(r.period_code ?? '')}`,
              html`${statusTag(String(r.status ?? ''), r.status === 'released' ? 'green' : 'amber', 'i-wallet')}
                <span class="dash-muted">${count(r.headcount)} employees · net ${peso(r.net_centavos)}</span>`,
            ),
          )}
          ${
            typeof d.awaiting_my_approval === 'number'
              ? fact('Waiting for your approval', html`<span class="dash-num">${count(d.awaiting_my_approval)}</span>`)
              : null
          }
        </dl>
        ${session.can('reports.payroll') ? link('/reports/payroll', 'Open payroll reports') : null}`;
    },
  };
}

/** @param {WidgetSession} session @returns {WidgetRenderer} */
export function createHeadcountWidget(session) {
  return {
    title: 'Headcount',
    render(data) {
      const d = obj(data);
      return html`<dl class="dash-facts">
          ${fact('Active employees', html`<span class="dash-num" data-headcount>${count(d.active)}</span>`)}
          ${fact('Hired this month', count(d.hires))} ${fact('Separated this month', count(d.separations))}
          ${fact('As of', String(d.as_of ?? '—'))}
        </dl>
        ${session.can('reports.employees') ? link('/reports/employees', 'Open employee reports') : null}`;
    },
  };
}

/** @returns {WidgetRenderer} */
export function createPendingActionsWidget() {
  return {
    title: 'Pending actions',
    render(data) {
      const items = Array.isArray(obj(data).items) ? obj(data).items : [];
      return items.length === 0
        ? html`<p class="dash-muted">${icon('i-check-circle')} Nothing is waiting for you.</p>`
        : html`<ul class="dash-list" data-pending>
            ${items.map(
              (/** @type {any} */ i) =>
                html`<li>
                  <a class="dash-link" href="${String(i.href ?? '/')}">${PENDING[i.kind] ?? String(i.kind)}</a>
                  <span class="tag tag--amber">${count(i.count)}</span>
                </li>`,
            )}
          </ul>`;
    },
  };
}
