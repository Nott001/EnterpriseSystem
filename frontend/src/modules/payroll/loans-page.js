// @ts-check
/**
 * /payroll/loans — loans and savings deposits (spec 10 §4.4, ADR 034 items 7 and 9). Per employee: type, principal
 * (or the recurring amount for savings), amortization per cut-off, start period, balance and status, with the
 * ledger history in a drawer. Runs prefill each active loan's deduction from its start period on; a paused loan is
 * skipped. The principal locks once anything has been posted.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import { newIdempotencyKey } from '../../core/idempotency.js';
import '../../components/app-data-table.js';
import '../../components/app-drawer.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import { wireEmployeeSearch } from '../people/employee-search.js';
import '../../styles/payroll.css';
import { payrollDeps } from './deps.js';
import {
  GROUPS,
  LOAN_STATUS,
  LOAN_TYPES,
  amountText,
  errorText,
  formAlert,
  formDialog,
  formatDateTime,
  pageHead,
  peso,
  readAmount,
  showAlert,
  statusTag,
  valueOf,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */
/** @typedef {import('./deps.js').PayrollDeps} PayrollDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/**
 * @param {HTMLSelectElement} select
 * @param {[string, string][]} options value, label
 */
function fillSelect(select, options) {
  select.replaceChildren(
    ...options.map(([value, label]) => {
      const option = document.createElement('option');
      option.value = value;
      option.textContent = label;
      return option;
    }),
  );
}

/** @param {PayrollDeps} deps */
export function newLoanDialog(deps) {
  const year = new Date().getUTCFullYear();
  /** @type {{ body: string, key: string } | null} */
  let pendingRequest = null;
  const fields = html`<app-form-field
      label="Find employee"
      hint="Name or employee number. Matching active employees appear below."
    >
      <input
        class="input"
        type="search"
        name="employee_q"
        autocomplete="off"
        maxlength="100"
        aria-controls="loan-employee-results"
        aria-describedby="loan-employee-status"
      />
    </app-form-field>
    <p class="field__hint" id="loan-employee-status" role="status" data-employee-status></p>
    <ul
      class="search-results"
      id="loan-employee-results"
      aria-label="Matching employees"
      data-employee-results
      hidden
    ></ul>
    <app-form-field label="Employee" required>
      <select class="select" name="employee_id">
        <option value="">Search first</option>
      </select>
    </app-form-field>
    <app-form-field label="Type" required>
      <select class="select" name="type">
        ${Object.entries(LOAN_TYPES).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
      </select>
    </app-form-field>
    <app-form-field label="Principal (₱)" hint="For a savings deposit, the opening balance (often 0)." required>
      <input class="input" name="principal" inputmode="decimal" autocomplete="off" />
    </app-form-field>
    <app-form-field label="Deduction per cut-off (₱)" required>
      <input class="input" name="amortization" inputmode="decimal" autocomplete="off" />
    </app-form-field>
    <div class="payroll-pair">
      <app-form-field label="Payroll group">
        <select class="select" name="payroll_group">
          ${Object.entries(GROUPS).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
        </select>
      </app-form-field>
      <app-form-field label="Year">
        <input class="input" name="year" inputmode="numeric" maxlength="4" autocomplete="off" value="${String(year)}" />
      </app-form-field>
    </div>
    <app-form-field
      label="Start period"
      hint="Deductions begin with this period's run. No periods? Generate them from New run."
      required
    >
      <select class="select" name="start_period_id"></select>
    </app-form-field>`;

  return formDialog({
    heading: 'Add loan or savings deposit',
    fields,
    onOpen: (form) => {
      const employee = /** @type {HTMLSelectElement} */ (form.elements.namedItem('employee_id'));
      const period = /** @type {HTMLSelectElement} */ (form.elements.namedItem('start_period_id'));
      wireEmployeeSearch({
        api: deps.api,
        input: /** @type {HTMLInputElement} */ (form.elements.namedItem('employee_q')),
        select: employee,
        results: /** @type {HTMLElement} */ (form.querySelector('[data-employee-results]')),
        status: /** @type {HTMLElement} */ (form.querySelector('[data-employee-status]')),
        emptyLabel: 'Search first',
      });
      const periods = async () => {
        const y = valueOf(form, 'year');
        if (!/^\d{4}$/.test(y)) return fillSelect(period, []);
        try {
          const list =
            (
              await deps.api.get('/payroll/periods', {
                query: { filter: { payroll_group: valueOf(form, 'payroll_group'), year: y } },
              })
            ).data ?? [];
          fillSelect(
            period,
            list.map((/** @type {any} */ p) => [p.id, p.code]),
          );
        } catch {
          fillSelect(period, []);
        }
      };
      /** @type {HTMLElement | null} */ (form.elements.namedItem('payroll_group'))?.addEventListener(
        'change',
        () => void periods(),
      );
      /** @type {HTMLElement | null} */ (form.elements.namedItem('year'))?.addEventListener(
        'change',
        () => void periods(),
      );
      void periods();
    },
    collect: (form) => {
      /** @type {Record<string, string>} */
      const errors = {};
      const principal = readAmount(valueOf(form, 'principal'), { required: true });
      const amortization = readAmount(valueOf(form, 'amortization'), { required: true });
      if (!valueOf(form, 'employee_id')) errors.employee_id = 'Choose an employee.';
      if (principal.error) errors.principal = principal.error;
      if (amortization.error) errors.amortization = amortization.error;
      else if (amortization.centavos === 0) errors.amortization = 'Enter an amount above zero.';
      if (!valueOf(form, 'start_period_id')) errors.start_period_id = 'Choose a start period.';
      if (Object.keys(errors).length) return { errors };
      return {
        body: {
          employee_id: valueOf(form, 'employee_id'),
          type: valueOf(form, 'type'),
          principal_centavos: principal.centavos,
          amortization_centavos: amortization.centavos,
          start_period_id: valueOf(form, 'start_period_id'),
        },
      };
    },
    save: async (body) => {
      const serialized = JSON.stringify(body);
      if (pendingRequest?.body !== serialized) pendingRequest = { body: serialized, key: newIdempotencyKey() };
      const saved = await deps.api.post('/payroll/loans', body, { idempotencyKey: pendingRequest.key });
      pendingRequest = null;
      return saved.data;
    },
  });
}

/** @param {PayrollDeps} deps @param {any} loan a loan with its detail (`principal_editable`) */
export function editLoanDialog(deps, loan) {
  const fields = html`<p>${loan.employee.name}: ${loan.type_label}, balance ${peso(loan.balance_centavos)}.</p>
    ${
      loan.principal_editable
        ? html`<app-form-field label="Principal (₱)" required>
            <input
              class="input"
              name="principal"
              inputmode="decimal"
              autocomplete="off"
              value="${amountText(loan.principal_centavos)}"
            />
          </app-form-field>`
        : html`<p class="text-muted">The principal is fixed now that deductions have been posted.</p>`
    }
    <app-form-field label="Deduction per cut-off (₱)" required>
      <input
        class="input"
        name="amortization"
        inputmode="decimal"
        autocomplete="off"
        value="${amountText(loan.amortization_centavos)}"
      />
    </app-form-field>
    <app-form-field label="Status" hint="A paused loan is skipped by new runs.">
      <select class="select" name="status">
        ${Object.entries(LOAN_STATUS).map(([v, [l]]) => html`<option value="${v}">${l}</option>`)}
      </select>
    </app-form-field>`;
  return formDialog({
    heading: `Edit ${loan.type_label}`,
    fields,
    onOpen: (form) => {
      /** @type {HTMLSelectElement} */ (form.elements.namedItem('status')).value = loan.status;
    },
    collect: (form) => {
      /** @type {Record<string, string>} */
      const errors = {};
      /** @type {Record<string, unknown>} */
      const body = {};
      if (loan.principal_editable) {
        const p = readAmount(valueOf(form, 'principal'), { required: true });
        if (p.error) errors.principal = p.error;
        else if (p.centavos !== loan.principal_centavos) body.principal_centavos = p.centavos;
      }
      const a = readAmount(valueOf(form, 'amortization'), { required: true });
      if (a.error) errors.amortization = a.error;
      else if (a.centavos === 0) errors.amortization = 'Enter an amount above zero.';
      else if (a.centavos !== loan.amortization_centavos) body.amortization_centavos = a.centavos;
      const status = valueOf(form, 'status');
      if (status !== loan.status) body.status = status;
      if (Object.keys(errors).length) return { errors };
      return Object.keys(body).length ? { body } : null;
    },
    save: async (body) => (await deps.api.patch(`/payroll/loans/${loan.id}`, body, { ifMatch: loan.etag })).data,
  });
}

/** @param {any} loan */
function ledgerView(loan) {
  return html`<div class="stack">
    <dl class="detail-list">
      <dt>Employee</dt>
      <dd>${loan.employee.name} (${loan.employee.employee_no ?? ''})</dd>
      <dt>Type</dt>
      <dd>${loan.type_label}</dd>
      <dt>Principal</dt>
      <dd>${peso(loan.principal_centavos)}</dd>
      <dt>Deduction per cut-off</dt>
      <dd>${peso(loan.amortization_centavos)}</dd>
      <dt>Balance</dt>
      <dd>${peso(loan.balance_centavos)}</dd>
      <dt>Start period</dt>
      <dd>${loan.start_period?.code ?? ''}</dd>
      <dt>Status</dt>
      <dd>${statusTag(LOAN_STATUS, loan.status)}</dd>
    </dl>
    <h3 class="card__title">History</h3>
    ${
      loan.ledger.length === 0
        ? html`<p class="text-muted">Nothing posted yet. Deductions post when a pay run is released.</p>`
        : html`<div class="table-wrap" role="region" aria-label="Loan history" tabindex="0">
            <table class="table">
              <caption class="visually-hidden">
                Loan history
              </caption>
              <thead>
                <tr>
                  <th scope="col">Period</th>
                  <th scope="col" class="align-end">Amount</th>
                  <th scope="col" class="align-end">Balance after</th>
                  <th scope="col">Posted</th>
                </tr>
              </thead>
              <tbody>
                ${loan.ledger.map(
                  (/** @type {any} */ g) =>
                    html`<tr>
                      <td><a href="/payroll/runs/${g.run_id}">${g.period_code}</a></td>
                      <td class="align-end">${peso(g.amount_centavos)}</td>
                      <td class="align-end">${peso(g.balance_after_centavos)}</td>
                      <td>${formatDateTime(g.posted_at)}</td>
                    </tr>`,
                )}
              </tbody>
            </table>
          </div>`
    }
  </div>`;
}

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createLoansPage(getDeps = payrollDeps) {
  return {
    title: 'Loans and savings',
    permission: 'payroll.prepare',
    async render(container) {
      const deps = getDeps();
      const fragment = html`${pageHead(
          'Loans and savings',
          html`<button type="button" class="btn btn--primary" data-add>
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
            <span>Add loan or savings</span>
          </button>`,
        )}
        <form class="payroll-pair" data-filters>
          <app-form-field label="Status">
            <select class="select" name="status">
              <option value="">Any status</option>
              ${Object.entries(LOAN_STATUS).map(([v, [l]]) => html`<option value="${v}">${l}</option>`)}
            </select>
          </app-form-field>
          <app-form-field label="Type">
            <select class="select" name="type">
              <option value="">Any type</option>
              ${Object.entries(LOAN_TYPES).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
            </select>
          </app-form-field>
        </form>
        ${formAlert()}
        <app-data-table caption="Loans and savings" caption-hidden></app-data-table>
        <app-drawer heading="Loan"></app-drawer>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const filters = /** @type {HTMLFormElement} */ (fragment.querySelector('[data-filters]'));
      const drawer = /** @type {any} */ (fragment.querySelector('app-drawer'));
      /** @type {any[]} */
      let rows = [];
      const state = { page: 1, size: 25 };
      table.columns = [
        {
          key: 'employee',
          label: 'Employee',
          card: 'title',
          format: (e) => `${e.name ?? ''} (${e.employee_no ?? ''})`,
        },
        { key: 'status', label: 'Status', card: 'tag', format: (s) => statusTag(LOAN_STATUS, s) },
        { key: 'type_label', label: 'Type' },
        { key: 'principal_centavos', label: 'Principal', align: 'end', format: (v) => peso(v) },
        { key: 'amortization_centavos', label: 'Per cut-off', align: 'end', format: (v) => peso(v) },
        { key: 'balance_centavos', label: 'Balance', align: 'end', format: (v) => peso(v) },
        { key: 'start_period', label: 'Starts', format: (p) => p?.code ?? '' },
        {
          key: 'id',
          label: 'Actions',
          format: (_v, row) =>
            html`<div class="btn-row">
              <button type="button" class="btn btn--ghost btn--sm" data-history="${row.id}">
                History<span class="visually-hidden">${` of ${row.employee.name}'s ${row.type_label}`}</span>
              </button>
              <button type="button" class="btn btn--ghost btn--sm" data-edit="${row.id}">
                Edit<span class="visually-hidden">${` ${row.employee.name}'s ${row.type_label}`}</span>
              </button>
            </div>`,
        },
      ];
      table.loading = true;
      container.replaceChildren(fragment);

      const load = async () => {
        const data = new FormData(filters);
        /** @type {Record<string, string>} */
        const filter = {};
        for (const key of ['status', 'type']) {
          const v = String(data.get(key) ?? '');
          if (v) filter[key] = v;
        }
        try {
          const result = await deps.api.get('/payroll/loans', {
            query: { filter, page: { number: state.page, size: state.size } },
          });
          rows = result.data ?? [];
          table.rows = rows;
          table.total = result.meta?.page?.total ?? rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
        } catch (error) {
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };
      filters.addEventListener('change', () => {
        state.page = 1;
        void load();
      });
      table.addEventListener('app-table-query', (event) => {
        const { page, size } = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
        Object.assign(state, { page, size });
        void load();
      });
      container.querySelector('[data-add]')?.addEventListener('click', async () => {
        const loan = await newLoanDialog(deps);
        if (!loan) return;
        toast.show({ message: `${loan.type_label} added for ${loan.employee.name}.`, tone: 'success' });
        announce(`${loan.type_label} added.`);
        await load();
      });
      table.addEventListener('click', async (event) => {
        const target = /** @type {HTMLElement} */ (event.target);
        const editId = target.closest('[data-edit]')?.getAttribute('data-edit');
        const historyId = target.closest('[data-history]')?.getAttribute('data-history');
        const id = editId ?? historyId;
        if (!id) return;
        try {
          const loan = (await deps.api.get(`/payroll/loans/${id}`)).data;
          if (historyId) {
            drawer.setAttribute('heading', `${loan.type_label}: ${loan.employee.name}`);
            drawer.body.replaceChildren(ledgerView(loan));
            drawer.open();
            return;
          }
          const saved = await editLoanDialog(deps, loan);
          if (!saved) return;
          toast.show({ message: 'Loan saved.', tone: 'success' });
          announce('Loan saved.');
          await load();
        } catch (error) {
          showAlert(alert, errorText(error));
        }
      });
      await load();
    },
  };
}

export default createLoansPage();
