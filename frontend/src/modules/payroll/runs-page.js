// @ts-check
/**
 * /payroll — pay runs (spec 10 §4.1): period, group, rule set, status, headcount, totals, preparer and approver,
 * newest first. With `payroll.prepare`: New run, which can generate the year's periods, picks a period without a
 * run, and may override the default rule set with a reason (ADR 034 item 12).
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/payroll.css';
import { goTo, payrollDeps } from './deps.js';
import {
  GROUPS,
  PREPARE,
  RUN_STATUS,
  dateText,
  errorText,
  formAlert,
  formDialog,
  pageHead,
  peso,
  showAlert,
  statusTag,
  valueOf,
  whoRunTakes,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */
/** @typedef {import('./deps.js').PayrollDeps} PayrollDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/** Today's date on this device, as YYYY-MM-DD. */
function localToday() {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

/**
 * The period a new run starts on: the open period containing `today`, else the latest open one that has started,
 * else the first. Defaulting to January put new hires outside the run without a word. -1 when there is none.
 * @param {{ start_date: string, end_date: string }[]} open sorted by start date
 * @param {string} today YYYY-MM-DD
 */
export function defaultPeriodIndex(open, today) {
  if (open.length === 0) return -1;
  const current = open.findIndex((p) => p.start_date <= today && today <= p.end_date);
  if (current >= 0) return current;
  const started = open.map((p) => p.start_date <= today).lastIndexOf(true);
  return Math.max(started, 0);
}

/**
 * The New run dialog. Periods load per group and year; "Generate periods" fills a year that has none.
 * @param {PayrollDeps} deps
 */
export function newRunDialog(deps) {
  const year = new Date().getUTCFullYear();
  const fields = html`<app-form-field label="Payroll group" required>
      <select class="select" name="payroll_group">
        ${Object.entries(GROUPS).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
      </select>
    </app-form-field>
    <app-form-field label="Year" required>
      <input class="input" name="year" inputmode="numeric" maxlength="4" autocomplete="off" value="${String(year)}" />
    </app-form-field>
    <div class="btn-row">
      <button type="button" class="btn btn--neutral" data-generate>Generate periods for this year</button>
    </div>
    <p class="text-muted" data-period-note role="status"></p>
    <app-form-field label="Period" hint="Periods that already have a run are left out." required>
      <select class="select" name="period_id"></select>
    </app-form-field>
    <app-form-field label="Rule set" hint="Leave as default unless told otherwise. Choosing another needs a reason.">
      <select class="select" name="rule_set_id">
        <option value="">Default for the period</option>
      </select>
    </app-form-field>
    <app-form-field label="Reason for another rule set" data-override-reason hidden>
      <textarea class="textarea" name="rule_set_override_reason" maxlength="255"></textarea>
    </app-form-field>`;

  /** @type {HTMLFormElement | null} */
  let formRef = null;
  /** The group and year the period list shows, and the latest request: a reply to an older one is dropped. */
  let shown = '';
  let request = 0;
  /**
   * Lists the open periods for the chosen group and year. A change event that leaves both as they were (the year
   * field losing focus, say) keeps the list and the chosen period; `force` reloads after generating periods.
   * @param {{ force?: boolean }} [options]
   */
  const loadPeriods = async ({ force = false } = {}) => {
    const form = /** @type {HTMLFormElement} */ (formRef);
    const select = /** @type {HTMLSelectElement} */ (form.elements.namedItem('period_id'));
    const note = /** @type {HTMLElement} */ (form.querySelector('[data-period-note]'));
    const group = valueOf(form, 'payroll_group');
    const y = valueOf(form, 'year');
    if (!force && `${group}:${y}` === shown) return;
    shown = `${group}:${y}`;
    const mine = ++request;
    if (!/^\d{4}$/.test(y)) {
      select.replaceChildren();
      note.textContent = 'Enter a four-digit year.';
      return;
    }
    try {
      const periods =
        (await deps.api.get('/payroll/periods', { query: { filter: { payroll_group: group, year: y } } })).data ?? [];
      if (mine !== request) return;
      const chosen = select.value;
      const open = periods.filter((/** @type {any} */ p) => !p.run);
      select.replaceChildren();
      for (const p of open) {
        const option = document.createElement('option');
        option.value = p.id;
        option.textContent = `${p.code}: ${dateText(p.start_date)} – ${dateText(p.end_date)}, paid ${dateText(p.pay_date)}`;
        select.append(option);
      }
      const keep = open.findIndex((/** @type {any} */ p) => p.id === chosen);
      select.selectedIndex = keep >= 0 ? keep : defaultPeriodIndex(open, localToday());
      note.textContent =
        periods.length === 0
          ? `No ${GROUPS[group].toLowerCase()} periods for ${y} yet. Generate them first.`
          : open.length === 0
            ? `Every ${GROUPS[group].toLowerCase()} period in ${y} already has a run.`
            : '';
    } catch (error) {
      if (mine === request) note.textContent = errorText(error);
    }
  };

  return formDialog({
    heading: 'New pay run',
    saveLabel: 'Create run',
    fields,
    onOpen: (form) => {
      formRef = form;
      const reason = /** @type {HTMLElement} */ (form.querySelector('[data-override-reason]'));
      const ruleSet = /** @type {HTMLSelectElement} */ (form.elements.namedItem('rule_set_id'));
      ruleSet.addEventListener('change', () => {
        reason.hidden = ruleSet.value === '';
      });
      /** @type {HTMLElement | null} */ (form.elements.namedItem('payroll_group'))?.addEventListener(
        'change',
        () => void loadPeriods(),
      );
      /** @type {HTMLElement | null} */ (form.elements.namedItem('year'))?.addEventListener(
        'change',
        () => void loadPeriods(),
      );
      form.querySelector('[data-generate]')?.addEventListener('click', async () => {
        const note = /** @type {HTMLElement} */ (form.querySelector('[data-period-note]'));
        try {
          const result = await deps.api.post('/payroll/periods', {
            year: Number(valueOf(form, 'year')),
            payroll_group: valueOf(form, 'payroll_group'),
          });
          await loadPeriods({ force: true });
          note.textContent = result.meta?.created
            ? `${result.meta.created} periods created.`
            : 'The periods already exist.';
        } catch (error) {
          note.textContent = errorText(error);
        }
      });
      void loadPeriods();
      void deps.api
        .get('/payroll/rule-sets')
        .then((r) => {
          for (const s of r.data ?? []) {
            if (s.status !== 'active') continue;
            const option = document.createElement('option');
            option.value = s.id;
            option.textContent = `${s.code} v${s.version}: ${s.name}`;
            ruleSet.append(option);
          }
        })
        .catch(() => {});
    },
    collect: (form) => {
      /** @type {Record<string, string>} */
      const errors = {};
      const period = valueOf(form, 'period_id');
      const ruleSet = valueOf(form, 'rule_set_id');
      const reason = valueOf(form, 'rule_set_override_reason');
      if (!period) errors.period_id = 'Choose a period.';
      if (ruleSet && !reason) errors.rule_set_override_reason = 'Give a reason for using another rule set.';
      if (Object.keys(errors).length) return { errors };
      return {
        body: { period_id: period, ...(ruleSet ? { rule_set_id: ruleSet, rule_set_override_reason: reason } : {}) },
      };
    },
    save: async (body) => (await deps.api.post('/payroll/runs', body)).data,
  });
}

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createRunsPage(getDeps = payrollDeps) {
  return {
    title: 'Pay runs',
    permission: 'payroll.prepare|payroll.approve',
    async render(container) {
      const deps = getDeps();
      const prepare = deps.session.can(PREPARE);
      const fragment = html`${pageHead(
          'Pay runs',
          prepare
            ? html`<button type="button" class="btn btn--primary" data-new>
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
                <span>New run</span>
              </button>`
            : null,
        )}
        <div class="payroll-filters">
          <app-form-field label="Status">
            <select class="select" name="status">
              <option value="">Any status</option>
              ${Object.entries(RUN_STATUS).map(([v, [l]]) => html`<option value="${v}">${l}</option>`)}
            </select>
          </app-form-field>
        </div>
        ${formAlert()}
        <app-data-table caption="Pay runs" caption-hidden row-href="/payroll/runs/{id}"></app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const status = /** @type {HTMLSelectElement} */ (fragment.querySelector('select[name="status"]'));
      table.columns = [
        {
          key: 'period',
          label: 'Period',
          card: 'title',
          format: (p) => p.code,
        },
        { key: 'status', label: 'Status', card: 'tag', format: (s) => statusTag(RUN_STATUS, s) },
        { key: 'payroll_group', label: 'Group', format: (g) => GROUPS[g] ?? g },
        { key: 'pay_date', label: 'Pay date', format: (_v, r) => dateText(r.period.pay_date) },
        { key: 'rule_set', label: 'Rule set', format: (s) => `${s.code} v${s.version}` },
        { key: 'headcount', label: 'Employees', align: 'end' },
        { key: 'gross', label: 'Gross', align: 'end', format: (_v, r) => peso(r.totals.gross_centavos) },
        { key: 'deductions', label: 'Deductions', align: 'end', format: (_v, r) => peso(r.totals.deductions_centavos) },
        { key: 'net', label: 'Net', align: 'end', format: (_v, r) => peso(r.totals.net_centavos) },
        { key: 'created_by', label: 'Prepared by', format: (p) => p?.display_name ?? '' },
        { key: 'approved_by', label: 'Approved by', format: (p) => p?.display_name ?? '—' },
      ];
      const state = { page: 1, size: 25 };
      table.loading = true;
      container.replaceChildren(fragment);

      const load = async () => {
        try {
          const result = await deps.api.get('/payroll/runs', {
            query: {
              ...(status.value ? { filter: { status: status.value } } : {}),
              page: { number: state.page, size: state.size },
            },
          });
          table.rows = result.data ?? [];
          table.total = result.meta?.page?.total ?? table.rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
        } catch (error) {
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };
      status.addEventListener('change', () => {
        state.page = 1;
        void load();
      });
      table.addEventListener('app-table-query', (event) => {
        const { page, size } = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
        Object.assign(state, { page, size });
        void load();
      });
      container.querySelector('[data-new]')?.addEventListener('click', async () => {
        const run = await newRunDialog(deps);
        if (!run) return;
        toast.show(
          run.headcount === 0
            ? {
                message: `Pay run for ${run.period.code} created with no employees. ${whoRunTakes(run)}`,
                tone: 'info',
                timeout: 10000,
              }
            : { message: `Pay run for ${run.period.code} created.`, tone: 'success' },
        );
        announce(`Pay run for ${run.period.code} created.`);
        goTo(deps, `/payroll/runs/${run.id}`);
      });
      await load();
    },
  };
}

export default createRunsPage();
