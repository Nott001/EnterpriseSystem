// @ts-check
/**
 * /reports/sales — sales reports (spec 11 §3.1), one tab each. A tab loads when first opened. Filter choices for
 * terminal, profile and cashier come from the scoped sales projections over the last year, so a Supervisor is
 * offered only their own terminals. Every value in a chart or the heatmap is also in a table as text.
 */
import { html } from '../../core/html.js';
import '../../components/app-tabs.js';
import '../../styles/reports.css';
import { reportsDeps, manilaToday } from './deps.js';
import { renderReport } from './report-scaffold.js';
import { METHODS, WEEKDAYS, manilaTime, num, pageHead, percent, peso } from './shared.js';
import { barChart } from './svg-chart.js';

/** @typedef {import('../../components/app-data-table.js').Column} Column */
/** @typedef {import('./report-scaffold.js').FilterDef} FilterDef */

/** @param {string} key @param {string} label */
const money = (key, label, sortable = false) => ({
  key,
  label,
  align: /** @type {const} */ ('end'),
  sortable,
  format: peso,
});
/** @param {string} key @param {string} label */
const count = (key, label, sortable = false) => ({
  key,
  label,
  align: /** @type {const} */ ('end'),
  sortable,
  format: num,
});

const SUMMARY = [
  count('sale_count', 'Sales', true),
  money('gross_centavos', 'Gross'),
  money('discount_centavos', 'Discounts'),
  money('net_centavos', 'Net', true),
  money('vat_centavos', 'VAT'),
  money('vat_exempt_centavos', 'VAT-exempt'),
  count('void_count', 'Voids'),
  money('refund_centavos', 'Refunds'),
  money('net_after_refunds_centavos', 'Net after refunds'),
  money('average_ticket_centavos', 'Average ticket'),
];

const PRODUCT = [
  count('qty', 'Qty', true),
  money('gross_centavos', 'Gross'),
  money('discount_centavos', 'Discounts'),
  money('net_centavos', 'Net', true),
  { key: 'share_ppm', label: 'Share', align: /** @type {const} */ ('end'), format: percent },
  count('refund_qty', 'Refunded qty'),
  money('refund_centavos', 'Refunds'),
];

/**
 * @typedef {object} SalesTab
 * @property {string} name The report: endpoint `/reports/sales/{name}`, export `sales.{name}`.
 * @property {string} label
 * @property {Column[]} columns
 * @property {string[]} filters Filter names, from FILTERS.
 * @property {(rows: any[]) => Node | null} [chart]
 * @property {string} [exportKey]
 * @property {boolean} [heatmap]
 */

/** @type {SalesTab[]} */
export const TABS = [
  {
    name: 'daily',
    label: 'Daily',
    columns: [{ key: 'date', label: 'Date', sortable: true, card: 'title' }, ...SUMMARY],
    filters: ['terminal', 'profile', 'cashier'],
    chart: (rows) =>
      rows.length > 1
        ? barChart(
            [...rows].sort((a, b) => (a.date < b.date ? -1 : 1)).map((r) => ({ label: r.date, value: r.net_centavos })),
            { label: 'Net sales per day', format: peso },
          )
        : null,
  },
  {
    name: 'by-product',
    label: 'Products',
    columns: [
      { key: 'name', label: 'Product', sortable: true, card: 'title' },
      { key: 'sku', label: 'SKU' },
      { key: 'page_name', label: 'Page' },
      ...PRODUCT,
    ],
    filters: ['terminal', 'profile'],
  },
  {
    name: 'by-page',
    label: 'Pages',
    columns: [{ key: 'page_name', label: 'Page', sortable: true, card: 'title', format: (v) => v ?? '—' }, ...PRODUCT],
    filters: ['terminal', 'profile'],
  },
  {
    name: 'by-profile',
    label: 'Profiles',
    columns: [{ key: 'profile_name', label: 'Profile', sortable: true, card: 'title' }, ...SUMMARY],
    filters: ['terminal', 'cashier'],
  },
  {
    name: 'by-cashier',
    label: 'Cashiers',
    columns: [{ key: 'cashier_name', label: 'Cashier', sortable: true, card: 'title' }, ...SUMMARY],
    filters: ['terminal', 'profile'],
  },
  {
    name: 'by-terminal',
    label: 'Terminals',
    columns: [{ key: 'terminal_code', label: 'Terminal', sortable: true, card: 'title' }, ...SUMMARY],
    filters: ['terminal', 'profile', 'cashier'],
  },
  {
    name: 'transactions',
    label: 'Transactions',
    columns: [
      { key: 'receipt_no', label: 'Receipt', sortable: true, card: 'title' },
      { key: 'completed_at', label: 'Time', sortable: true, format: manilaTime },
      { key: 'status', label: 'Status', card: 'tag' },
      { key: 'terminal_code', label: 'Terminal' },
      { key: 'cashier_name', label: 'Cashier' },
      { key: 'profile_name', label: 'Profile' },
      count('qty', 'Qty'),
      money('gross_centavos', 'Gross'),
      money('discount_centavos', 'Discounts'),
      money('net_centavos', 'Net'),
      {
        key: 'payment_methods',
        label: 'Paid by',
        format: (m) => (m ?? []).map((/** @type {string} */ x) => METHODS[x] ?? x).join(', '),
      },
    ],
    filters: ['terminal', 'profile', 'cashier', 'status', 'receipt_no'],
  },
  {
    name: 'discounts',
    label: 'Discounts',
    columns: [
      { key: 'discount_code', label: 'Discount', sortable: true, card: 'title' },
      count('line_count', 'Lines', true),
      money('discount_centavos', 'Discount', true),
      money('vat_exempt_centavos', 'VAT-exempt sales'),
    ],
    filters: ['terminal', 'discount'],
  },
  {
    name: 'discount-lines',
    label: 'Discounted lines',
    columns: [
      { key: 'receipt_no', label: 'Receipt', card: 'title' },
      { key: 'completed_at', label: 'Time', format: manilaTime },
      { key: 'terminal_code', label: 'Terminal' },
      { key: 'name', label: 'Item' },
      count('qty', 'Qty'),
      { key: 'discount_code', label: 'Discount' },
      money('discount_centavos', 'Discount'),
      { key: 'reference', label: 'Reference (masked)', format: (v) => v ?? '—' },
    ],
    filters: ['terminal', 'discount'],
  },
  {
    name: 'payments',
    label: 'Payments',
    columns: [
      { key: 'method', label: 'Method', sortable: true, card: 'title', format: (m) => METHODS[m] ?? m },
      count('payment_count', 'Payments', true),
      money('amount_centavos', 'Amount (net of change)', true),
    ],
    filters: ['terminal', 'method'],
  },
  {
    name: 'payment-references',
    label: 'Payment references',
    columns: [
      { key: 'receipt_no', label: 'Receipt', card: 'title' },
      { key: 'completed_at', label: 'Time', format: manilaTime },
      { key: 'terminal_code', label: 'Terminal' },
      { key: 'method', label: 'Method', format: (m) => METHODS[m] ?? m },
      { key: 'provider', label: 'Provider', format: (v) => v ?? /** @type {any} */ ('—') },
      { key: 'reference_no', label: 'Reference', format: (v) => v ?? '—' },
      money('amount_centavos', 'Amount'),
    ],
    filters: ['terminal', 'method'],
  },
  {
    name: 'voids-refunds',
    label: 'Voids and refunds',
    columns: [
      { key: 'receipt_no', label: 'Receipt', card: 'title' },
      { key: 'kind', label: 'Kind', card: 'tag', format: (k) => (k === 'void' ? 'Void' : 'Refund') },
      { key: 'occurred_at', label: 'Time', format: manilaTime },
      { key: 'terminal_code', label: 'Terminal' },
      { key: 'cashier_name', label: 'Cashier' },
      money('amount_centavos', 'Amount'),
      { key: 'reason', label: 'Reason', format: (v) => v ?? '' },
      { key: 'authorized_by_name', label: 'Authorised by', format: (v) => v ?? '—' },
    ],
    filters: ['terminal', 'cashier'],
  },
  {
    name: 'readings',
    label: 'Readings',
    columns: [
      { key: 'type', label: 'Reading', card: 'title', format: (t) => `${t} reading` },
      { key: 'generated_at', label: 'Printed', format: manilaTime },
      { key: 'terminal_code', label: 'Terminal' },
      { key: 'opened_at', label: 'Shift opened', format: manilaTime },
      { key: 'closed_at', label: 'Shift closed', format: (t) => manilaTime(t) || 'Open' },
      count('sale_count', 'Sales'),
      money('net_centavos', 'Net'),
      money('expected_cash_centavos', 'Expected cash'),
      money('counted_cash_centavos', 'Counted cash'),
      money('variance_centavos', 'Variance'),
    ],
    filters: ['terminal'],
  },
  {
    name: 'heatmap',
    label: 'Busy hours',
    columns: [],
    filters: ['terminal'],
    heatmap: true,
  },
];

/** The report endpoint and export key a tab reads (the two "view" tabs share their parent's endpoint). */
/** @param {SalesTab} tab */
function endpointOf(tab) {
  if (tab.name === 'discount-lines') return { endpoint: '/reports/sales/discounts', view: 'lines' };
  if (tab.name === 'payment-references') return { endpoint: '/reports/sales/payments', view: 'references' };
  return { endpoint: `/reports/sales/${tab.name}`, view: null };
}

/**
 * The heatmap as a table: rows are weekdays, columns hours, every cell its count as text; the shade repeats it.
 * @param {any[]} rows
 */
export function heatmapTable(rows) {
  const hours = Array.from({ length: 24 }, (_, h) => h);
  const max = Math.max(1, ...rows.flatMap((r) => hours.map((h) => Number(r[`h${String(h).padStart(2, '0')}`] ?? 0))));
  const level = (/** @type {number} */ n) => (n === 0 ? 0 : Math.min(4, Math.ceil((n / max) * 4)));
  return html`<div class="heatmap-wrap" role="region" aria-label="Sales by weekday and hour" tabindex="0">
    <table class="heatmap" data-heatmap>
      <caption class="sr-only">
        Number of sales by weekday (rows) and hour of the day in Manila (columns)
      </caption>
      <thead>
        <tr>
          <th scope="col">Day</th>
          ${hours.map((h) => html`<th scope="col" abbr="${`${h}:00`}">${String(h).padStart(2, '0')}</th>`)}
        </tr>
      </thead>
      <tbody>
        ${rows.map((r) => {
          const day = WEEKDAYS[r.weekday - 1] ?? String(r.weekday);
          return html`<tr>
            <th scope="row">${day}</th>
            ${hours.map((h) => {
              const n = Number(r[`h${String(h).padStart(2, '0')}`] ?? 0);
              return html`<td data-level="${String(level(n))}">${String(n)}</td>`;
            })}
          </tr>`;
        })}
      </tbody>
    </table>
  </div>`;
}

/**
 * Choices for the terminal, profile and cashier filters from the scoped projections over the last year.
 * @param {import('./deps.js').ReportsDeps} deps
 * @returns {Promise<Record<string, Array<[string, string]>>>}
 */
async function filterChoices(deps) {
  const to = (deps.today ?? manilaToday)();
  const from = new Date(Date.parse(`${to}T00:00:00Z`) - 365 * 86_400_000).toISOString().slice(0, 10);
  /** @param {string} report @param {string} label */
  const choices = async (report, label) => {
    try {
      const { data } = await deps.api.get(`/reports/sales/${report}`, {
        query: { filter: { from, to }, page: { number: 1, size: 100 }, sort: label },
      });
      return (data ?? []).map((/** @type {any} */ r) => /** @type {[string, string]} */ ([r.id, r[label]]));
    } catch {
      return [];
    }
  };
  const [terminal, profile, cashier] = await Promise.all([
    choices('by-terminal', 'terminal_code'),
    choices('by-profile', 'profile_name'),
    choices('by-cashier', 'cashier_name'),
  ]);
  return { terminal, profile, cashier };
}

/**
 * @param {import('./deps.js').GetReportsDeps} [getDeps]
 * @returns {import('../../core/router.js').Page}
 */
export function createSalesReportsPage(getDeps = reportsDeps) {
  return {
    title: 'Sales reports',
    permission: 'reports.sales',
    async render(container) {
      const deps = getDeps();
      const choices = await filterChoices(deps);
      /** @type {Record<string, FilterDef>} */
      const FILTERS = {
        terminal: { name: 'terminal', label: 'Terminal', options: choices.terminal },
        profile: { name: 'profile', label: 'Profile', options: choices.profile },
        cashier: { name: 'cashier', label: 'Cashier', options: choices.cashier },
        status: {
          name: 'status',
          label: 'Status',
          options: [
            ['completed', 'Completed'],
            ['voided', 'Voided'],
          ],
        },
        receipt_no: { name: 'receipt_no', label: 'Receipt number' },
        discount: { name: 'discount', label: 'Discount code' },
        method: { name: 'method', label: 'Method', options: Object.entries(METHODS) },
      };
      const fragment = html`${pageHead('Sales reports')}
        <app-tabs label="Sales reports">
          ${TABS.map((t) => html`<section data-tab="${t.label}" data-report="${t.name}"></section>`)}
        </app-tabs>`;
      container.replaceChildren(fragment);
      /** @type {Set<string>} */
      const shown = new Set();

      /** @param {number} index */
      const open = async (index) => {
        const tab = TABS[index];
        if (!tab || shown.has(tab.name)) return;
        shown.add(tab.name);
        const panel = /** @type {HTMLElement} */ (container.querySelector(`section[data-report="${tab.name}"]`));
        const { endpoint, view } = endpointOf(tab);
        /** @type {HTMLElement | null} */
        let heat = null;
        if (tab.heatmap) {
          heat = document.createElement('div');
          panel.append(heat);
        }
        await renderReport(panel, deps, {
          title: tab.label,
          endpoint,
          columns: tab.heatmap
            ? [
                { key: 'weekday', label: 'Day', card: 'title', format: (d) => WEEKDAYS[d - 1] ?? String(d) },
                count('sale_count', 'Sales'),
                money('net_centavos', 'Net'),
              ]
            : tab.columns,
          filters: tab.filters.map((f) => FILTERS[f]),
          fixedFilter: view ? { view } : undefined,
          chart: tab.chart,
          exportKey: `sales.${tab.name}`,
          exportOptions:
            tab.name === 'discount-lines'
              ? { sensitive: [['reference', 'Full discount reference (ID number)', 'sales.read_discount_references']] }
              : undefined,
          onData: heat
            ? (rows) => {
                /** @type {HTMLElement} */ (heat).replaceChildren(heatmapTable(rows));
              }
            : undefined,
        });
        if (heat) panel.append(heat);
      };
      container.querySelector('app-tabs')?.addEventListener('app-tab-change', (event) => {
        void open(/** @type {CustomEvent<{ index: number }>} */ (event).detail.index);
      });
      await open(0);
    },
  };
}

export default createSalesReportsPage();
