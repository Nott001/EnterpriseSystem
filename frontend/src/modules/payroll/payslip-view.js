// @ts-check
/**
 * One payslip (spec 10 §4.2), as shown on screen and printed: company header, employee, period and pay date,
 * earnings (hours × rate), contributions, tax, loans, other deductions, totals, net pay, year to date, the rule
 * set code and a "Confidential" mark. Shared by the payslip page, batch printing and My Payslips.
 */
import { html } from '../../core/html.js';
import { GROUPS, breakdown, dateText, detailList, peso } from './shared.js';

/**
 * @param {any} p a payslip from `GET /payroll/payslips/:id`
 * @param {{ headingLevel?: 1 | 2 }} [options]
 */
export function payslipView(p, { headingLevel = 1 } = {}) {
  const t = p.totals;
  const title = `Payslip ${p.payslip_no}`;
  return html`<article class="payslip" aria-label="${title}">
    <header class="payslip__head">
      <div>
        <div class="payslip__company">${p.company?.trade_name || p.company?.legal_name || ''}</div>
        ${p.company?.legal_name && p.company?.trade_name ? html`<div class="text-muted">${p.company.legal_name}</div>` : null}
        ${p.company?.address ? html`<div class="text-muted">${p.company.address}</div>` : null}
        ${p.company?.tin ? html`<div class="text-muted">TIN ${p.company.tin}</div>` : null}
      </div>
      <div class="payslip__mark">Confidential</div>
    </header>
    ${headingLevel === 1 ? html`<h1 class="page-head__title">${title}</h1>` : html`<h2 class="card__title">${title}</h2>`}
    <div class="payslip__cols">
      ${detailList([
        ['Employee', `${p.employee.name} (${p.employee.employee_no})`],
        ['Department', p.employee.department],
        ['Position', p.employee.position],
      ])}
      ${detailList([
        ['Period', `${p.period.code}: ${dateText(p.period.start_date)} – ${dateText(p.period.end_date)}`],
        ['Pay date', dateText(p.period.pay_date)],
        ['Payroll group', GROUPS[p.period.payroll_group] ?? p.period.payroll_group ?? ''],
      ])}
    </div>
    ${breakdown(p.lines, [
      ['Gross pay', t.gross_centavos],
      ['Contributions', t.contributions_centavos],
      ['Withholding tax', t.tax_centavos],
      ['Loans and savings', t.loans_centavos],
      ['Other deductions', t.other_deductions_centavos],
      ['Total deductions', t.total_deductions_centavos],
    ])}
    <div class="payslip__net"><span>Net pay</span><span>${peso(t.net_centavos)}</span></div>
    <div class="payslip__cols">
      ${detailList([
        ['Year-to-date gross', peso(p.ytd?.gross_centavos)],
        ['Year-to-date tax', peso(p.ytd?.tax_centavos)],
        ['Year-to-date contributions', peso(p.ytd?.contributions_centavos)],
      ])}
      ${detailList([
        ['Rule set', `${p.rule_set.code} v${p.rule_set.version}`],
        ['Published', dateText(String(p.published_at).slice(0, 10))],
      ])}
    </div>
  </article>`;
}
