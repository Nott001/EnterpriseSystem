// @ts-check
/**
 * Labels, formatting and small renderers shared by the payroll pages (spec 10).
 */
import { html } from '../../core/html.js';
import { MoneyParseError, formatCentavos, parseMoney } from '../../core/money.js';
import { tag } from '../account/shared.js';

export { errorText, formAlert, showAlert, formatDateTime } from '../account/shared.js';
export { formDialog, valueOf, centavosOf, pageHead } from '../pos-admin/shared.js';

export const PREPARE = 'payroll.prepare';
export const APPROVE = 'payroll.approve';
export const RULES = 'payroll.rules.manage';

/** @type {Record<string, string>} */
export const GROUPS = { SEMI_MONTHLY: 'Semi-monthly', MONTHLY: 'Monthly' };

/** @type {Record<string, [string, string]>} label, tag tone */
export const RUN_STATUS = {
  draft: ['Draft', 'gray'],
  computed: ['Computed', 'blue'],
  submitted: ['Submitted', 'amber'],
  approved: ['Approved', 'green'],
  released: ['Released', 'green'],
};

/** @type {Record<string, [string, string]>} */
export const ENTRY_STATUS = {
  draft: ['Not computed', 'gray'],
  computed: ['Computed', 'blue'],
  error: ['Error', 'red'],
};

/** @type {Record<string, [string, string]>} */
export const RULE_SET_STATUS = { draft: ['Draft', 'amber'], active: ['Active', 'green'], retired: ['Retired', 'gray'] };

/** @type {Record<string, string>} */
export const LOAN_TYPES = {
  sss_loan: 'SSS loan',
  pagibig_loan: 'Pag-IBIG loan',
  salary_loan: 'Salary loan',
  faculty_savings_loan: 'Faculty savings loan',
  other_loan: 'Other loan',
  savings_deposit: 'Savings deposit',
};

/** @type {Record<string, [string, string]>} */
export const LOAN_STATUS = { active: ['Active', 'green'], paused: ['Paused', 'amber'], closed: ['Closed', 'gray'] };

/** Plain-language text for engine warning codes. @type {Record<string, string>} */
export const WARNINGS = {
  NET_NEGATIVE: 'Net pay is below zero. Reduce deductions or add earnings.',
  SSS_TRUE_UP_BELOW_ZERO: 'SSS for the month was already covered by the first cut-off.',
  PHILHEALTH_TRUE_UP_BELOW_ZERO: 'PhilHealth for the month was already covered by the first cut-off.',
  PAGIBIG_TRUE_UP_BELOW_ZERO: 'Pag-IBIG for the month was already covered by the first cut-off.',
};

/** @param {Record<string, [string, string]>} map @param {string} value */
export function statusTag(map, value) {
  const [label, tone] = map[value] ?? [value, 'gray'];
  return tag(label, /** @type {any} */ (tone));
}

/** @param {number | null | undefined} centavos */
export function peso(centavos) {
  return formatCentavos(Number(centavos ?? 0));
}

/** Hours × 100 → "88" or "87.5". @param {number | null | undefined} x100 */
export function hoursText(x100) {
  const v = Number(x100 ?? 0) / 100;
  return Number.isInteger(v) ? String(v) : v.toFixed(2).replace(/0$/, '');
}

/** "87.5" → 8750; null when not hours from 0 to 999.99 with at most 2 decimals. @param {string} text */
export function parseHours(text) {
  const t = text.trim();
  if (t === '') return 0;
  if (!/^\d{1,3}(\.\d{1,2})?$/.test(t)) return null;
  return Math.round(Number(t) * 100);
}

/** ppm → "5%" or "2.75%". @param {number} ppm */
export function percent(ppm) {
  const v = ppm / 10000;
  return `${Number.isInteger(v) ? v : String(Number(v.toFixed(4)))}%`;
}

/** @param {string} date YYYY-MM-DD */
export function dateText(date) {
  if (!date) return '';
  const d = new Date(`${date}T00:00:00Z`);
  return new Intl.DateTimeFormat('en-PH', { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' }).format(
    d,
  );
}

/**
 * Why a run has nobody to add: it takes only its own group's employees, hired by the period's end (ADR 034 item 14).
 * @param {any} run
 */
export function whoRunTakes(run) {
  const group = GROUPS[/** @type {keyof typeof GROUPS} */ (run.payroll_group)]?.toLowerCase() ?? '';
  return `This run takes ${group} employees hired on or before ${dateText(run.period.end_date)}. Check the employee's payroll group and date hired, or use a later period.`;
}

/** "2026-11-A" → "Nov 1–15, 2026" style label from a period object. @param {any} period */
export function periodText(period) {
  if (!period) return '';
  return `${period.code} (${dateText(period.start_date)} – ${dateText(period.end_date)})`;
}

/** @param {string[] | null | undefined} codes */
export function warningList(codes) {
  const list = Array.isArray(codes) ? codes : [];
  if (list.length === 0) return null;
  return html`<ul class="plain-list payroll-warnings">
    ${list.map((c) => html`<li>${WARNINGS[c] ?? c}</li>`)}
  </ul>`;
}

/** A label/value row list. @param {[string, unknown][]} rows */
export function detailList(rows) {
  return html`<dl class="detail-list">
    ${rows.map(
      ([label, value]) =>
        html`<dt>${label}</dt>
          <dd>${/** @type {any} */ (value ?? '')}</dd>`,
    )}
  </dl>`;
}

/** Centavos as editable text without the peso sign: 123450 → "1,234.50". @param {number | null | undefined} centavos */
export function amountText(centavos) {
  return peso(centavos).replace('₱', '');
}

/**
 * Reads an amount typed in a plain text field: `{ centavos }`, or `{ error }` with a message. Empty is 0 unless
 * `required`.
 * @param {string} text
 * @param {{ allowNegative?: boolean, required?: boolean }} [options]
 * @returns {{ centavos: number, error?: undefined } | { error: string, centavos?: undefined }}
 */
export function readAmount(text, { allowNegative = false, required = false } = {}) {
  if (text.trim() === '' && !required) return { centavos: 0 };
  try {
    return { centavos: parseMoney(text, { allowNegative }) };
  } catch (error) {
    return { error: error instanceof MoneyParseError ? error.message : 'Enter an amount like 1,234.50.' };
  }
}

/** "5" or "2.75" (percent) → ppm; null when not 0–100 with at most 4 decimals. @param {string} text */
export function parsePercentPpm(text) {
  const t = text.trim().replace(/%$/, '').trim();
  if (!/^\d{1,3}(\.\d{1,4})?$/.test(t)) return null;
  const [whole, frac = ''] = t.split('.');
  const ppm = Number(whole) * 10000 + Number(frac.padEnd(4, '0'));
  return ppm <= 1_000_000 ? ppm : null;
}

/** ppm → editable percent text without the sign. @param {number} ppm */
export function percentInput(ppm) {
  return percent(ppm).replace('%', '');
}

/** Lines grouped for display: earnings, contributions, tax, loans and savings, other deductions, adjustments. */
export const LINE_GROUPS = /** @type {const} */ ([
  ['earning', 'Earnings'],
  ['adjustment', 'Adjustments'],
  ['contribution', 'Contributions'],
  ['tax', 'Withholding tax'],
  ['loan', 'Loans'],
  ['savings', 'Savings'],
  ['other', 'Other deductions'],
]);

/**
 * A breakdown table per line kind, then the totals. Shared by the entry drawer, the sandbox and the payslip.
 * @param {any[]} lines
 * @param {[string, number][]} totals label, centavos
 */
export function breakdown(lines, totals) {
  const list = Array.isArray(lines) ? lines : [];
  return html`<div class="payroll-breakdown">
    ${LINE_GROUPS.map(([kind, label]) => {
      const rows = list.filter((l) => l.kind === kind);
      if (rows.length === 0) return null;
      return html`<table>
        <caption>
          ${label}
        </caption>
        <thead class="visually-hidden">
          <tr>
            <th scope="col">Item</th>
            <th scope="col">Amount</th>
          </tr>
        </thead>
        <tbody>
          ${rows.map(
            (l) =>
              html`<tr>
                <td>
                  ${l.label}${
                    l.quantity_x100 !== null &&
                    l.quantity_x100 !== undefined &&
                    l.rate_centavos !== null &&
                    l.rate_centavos !== undefined
                      ? html`<span class="payroll-grid__sub">
                          (${hoursText(l.quantity_x100)} h × ${peso(l.rate_centavos)})</span
                        >`
                      : null
                  }${l.note ? html`<div class="payroll-grid__sub">${l.note}</div>` : null}
                </td>
                <td>${peso(l.amount_centavos)}</td>
              </tr>`,
          )}
        </tbody>
      </table>`;
    })}
    <table>
      <caption>
        Totals
      </caption>
      <thead class="visually-hidden">
        <tr>
          <th scope="col">Total</th>
          <th scope="col">Amount</th>
        </tr>
      </thead>
      <tbody>
        ${totals.map(
          ([label, centavos], i) =>
            html`<tr class="${i === totals.length - 1 ? 'is-total' : ''}">
              <td>${label}</td>
              <td>${peso(centavos)}</td>
            </tr>`,
        )}
      </tbody>
    </table>
  </div>`;
}

/** The standard totals rows from a results/totals object. @param {any} t */
export function totalRows(t) {
  return /** @type {[string, number][]} */ ([
    ['Gross pay', t?.gross_centavos ?? 0],
    ['Total deductions', t?.total_deductions_centavos ?? 0],
    ['Net pay', t?.net_centavos ?? 0],
  ]);
}

/**
 * Fetches every page of a list (size 100), for small lists such as a run's entries when printing.
 * @param {import('./deps.js').PayrollDeps['api']} api
 * @param {string} path
 * @param {Record<string, unknown>} [query]
 * @param {(result: any) => { data: any[], total: number }} [pick]
 */
export async function fetchAll(
  api,
  path,
  query = {},
  pick = (r) => ({ data: r.data ?? [], total: r.meta?.page?.total ?? 0 }),
) {
  /** @type {any[]} */
  const all = [];
  for (let page = 1; page <= 50; page++) {
    const result = await api.get(path, { query: { ...query, page: { number: page, size: 100 } } });
    const { data, total } = pick(result);
    all.push(...data);
    if (all.length >= total || data.length === 0) break;
  }
  return all;
}
