// @ts-check
/**
 * /payroll/runs/:id — one pay run (spec 10 §4.1).
 *
 * - Summary: period, group, pay date, rule set (and any override reason), status and totals.
 * - Action bar by state and permission: Compute all, Add new employees, Submit (payroll.prepare); Approve, Reject
 *   with a reason, Release (payroll.approve, re-auth, Release and Approve send an Idempotency-Key); Print payslips
 *   once released.
 * - From 720px a spreadsheet-like grid (role="grid", roving tabindex): arrow keys move between cells, Home/End to
 *   the row's ends, Enter opens the entry (or saves the hours and moves down), Escape undoes a typed value. Hours
 *   save on change with If-Match; the entry and the run go back to DRAFT. Below 720px each entry is a card.
 * - Search by name or number, a status filter, and a totals footer.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import '../../components/app-pagination.js';
import { confirm } from '../../components/app-confirm.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/payroll.css';
import { askReason } from '../account/shared.js';
import { payrollDeps } from './deps.js';
import { openEntryDrawer } from './entry-drawer.js';
import {
  APPROVE,
  ENTRY_STATUS,
  GROUPS,
  PREPARE,
  RUN_STATUS,
  dateText,
  errorText,
  formAlert,
  formatDateTime,
  hoursText,
  pageHead,
  parseHours,
  peso,
  showAlert,
  statusTag,
  whoRunTakes,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */
/** @typedef {import('./deps.js').PayrollDeps} PayrollDeps */

const HOURS = /** @type {const} */ ([
  ['basic_hours_x100', 'Basic hours'],
  ['honorarium_hours_x100', 'Honorarium hours'],
  ['other_hours_x100', 'Other hours'],
]);

const AMOUNTS = /** @type {const} */ ([
  ['gross_centavos', 'Gross'],
  ['sss_centavos', 'SSS'],
  ['philhealth_centavos', 'PhilHealth'],
  ['pagibig_centavos', 'Pag-IBIG'],
  ['tax_centavos', 'Tax'],
  ['loans_centavos', 'Loans'],
  ['other_deductions_centavos', 'Other'],
  ['net_centavos', 'Net'],
]);

/** @param {string} status */
export function isEditable(status) {
  return status === 'draft' || status === 'computed';
}

/**
 * Which actions a person sees for a run in this state. `mayDecide` is the server's `may_decide`: false when this
 * person prepared, submitted or edited the run, so someone else must approve, reject or release it (ADR 042).
 * @param {string} status
 * @param {{ can: (code: string) => boolean }} session
 * @param {boolean} [mayDecide]
 */
export function actionsFor(status, session, mayDecide = true) {
  const prepare = session.can(PREPARE);
  const approve = session.can(APPROVE) && mayDecide;
  /** @type {string[]} */
  const out = [];
  if (prepare && isEditable(status)) out.push('compute', 'sync');
  if (prepare && status === 'computed') out.push('submit');
  if (approve && status === 'submitted') out.push('approve', 'reject');
  if (approve && status === 'approved') out.push('release', 'reject');
  if (status === 'released') out.push('print');
  return out;
}

/** @type {Record<string, [string, string]>} action → label, button class */
const ACTION_LABELS = {
  compute: ['Compute all', 'btn--primary'],
  sync: ['Add new employees', 'btn--neutral'],
  submit: ['Submit for approval', 'btn--primary'],
  approve: ['Approve', 'btn--primary'],
  reject: ['Reject', 'btn--danger'],
  release: ['Release payslips', 'btn--primary'],
};

/**
 * Arrow-key movement in the grid: the next [row, col], clamped to the grid.
 * @param {string} key
 * @param {[number, number]} at
 * @param {[number, number]} size rows, cols
 * @param {boolean} ctrl
 * @returns {[number, number] | null}
 */
export function moveIn(key, [r, c], [rows, cols], ctrl = false) {
  const clamp = (/** @type {number} */ v, /** @type {number} */ max) => Math.max(0, Math.min(max - 1, v));
  switch (key) {
    case 'ArrowUp':
      return [clamp(r - 1, rows), c];
    case 'ArrowDown':
      return [clamp(r + 1, rows), c];
    case 'ArrowLeft':
      return [r, clamp(c - 1, cols)];
    case 'ArrowRight':
      return [r, clamp(c + 1, cols)];
    case 'Home':
      return ctrl ? [0, 0] : [r, 0];
    case 'End':
      return ctrl ? [rows - 1, cols - 1] : [r, cols - 1];
    default:
      return null;
  }
}

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createRunPage(getDeps = payrollDeps) {
  let generation = 0;
  return {
    title: 'Pay run',
    permission: 'payroll.prepare|payroll.approve',
    async render(container, params = {}) {
      const mine = ++generation;
      const deps = getDeps();
      const id = String(params.id ?? '');
      const prepare = deps.session.can(PREPARE);
      const state = { q: '', status: '', page: 1, size: 100 };
      /** @type {any} */
      let run = null;
      /** @type {any[]} */
      let entries = [];
      /** The grid cell that holds the roving tab stop. @type {[number, number]} */
      let active = [0, 0];

      container.replaceChildren(html`<p class="text-muted" role="status">Loading the pay run…</p>`);

      const shell = html`<div class="stack">
        <div data-head></div>
        ${formAlert()}
        <div class="stack" data-summary></div>
        <div class="payroll-actions" role="group" aria-label="Pay run actions" data-actions></div>
        <form class="payroll-filters" role="search" data-filters>
          <app-form-field label="Search employees" hint="Name or employee number.">
            <input class="input" type="search" name="q" autocomplete="off" maxlength="100" />
          </app-form-field>
          <app-form-field label="Entry status">
            <select class="select" name="status">
              <option value="">Any status</option>
              ${Object.entries(ENTRY_STATUS).map(([v, [l]]) => html`<option value="${v}">${l}</option>`)}
            </select>
          </app-form-field>
        </form>
        <p class="text-muted" role="status" data-count></p>
        <div class="hide-below-md" data-grid></div>
        <ul class="payroll-cards hide-from-md" aria-label="Pay entries" data-cards></ul>
        <app-pagination hidden></app-pagination>
      </div>`;
      const alert = /** @type {HTMLElement} */ (shell.querySelector('[data-form-alert]'));
      const head = /** @type {HTMLElement} */ (shell.querySelector('[data-head]'));
      const summary = /** @type {HTMLElement} */ (shell.querySelector('[data-summary]'));
      const actions = /** @type {HTMLElement} */ (shell.querySelector('[data-actions]'));
      const gridHost = /** @type {HTMLElement} */ (shell.querySelector('[data-grid]'));
      const cards = /** @type {HTMLElement} */ (shell.querySelector('[data-cards]'));
      const count = /** @type {HTMLElement} */ (shell.querySelector('[data-count]'));
      const pager = /** @type {HTMLElement} */ (shell.querySelector('app-pagination'));
      const filters = /** @type {HTMLFormElement} */ (shell.querySelector('[data-filters]'));

      const canEditEntries = () => prepare && run !== null && isEditable(run.status);

      const renderHeader = () => {
        head.replaceChildren(
          pageHead(`Pay run ${run.period.code}`, html`<a class="btn btn--ghost" href="/payroll">Back to pay runs</a>`),
        );
        const t = run.totals;
        summary.replaceChildren(
          html`<div class="tag-row">
              ${statusTag(RUN_STATUS, run.status)}
              <span>${GROUPS[run.payroll_group] ?? run.payroll_group}</span>
              <span class="text-muted"
                >${dateText(run.period.start_date)} – ${dateText(run.period.end_date)}, paid
                ${dateText(run.period.pay_date)}</span
              >
            </div>
            ${run.rejected_reason && run.status === 'draft' ? html`<p class="alert alert--warning">Rejected: ${run.rejected_reason}</p>` : null}
            <div class="payroll-summary">
              <div class="kpi">
                <div class="kpi__label">Employees</div>
                <div class="kpi__value">${String(run.headcount)}</div>
              </div>
              <div class="kpi">
                <div class="kpi__label">Gross</div>
                <div class="kpi__value">${peso(t.gross_centavos)}</div>
              </div>
              <div class="kpi">
                <div class="kpi__label">Deductions</div>
                <div class="kpi__value">${peso(t.deductions_centavos)}</div>
              </div>
              <div class="kpi">
                <div class="kpi__label">Net pay</div>
                <div class="kpi__value">${peso(t.net_centavos)}</div>
              </div>
            </div>
            <dl class="detail-list">
              <dt>Rule set</dt>
              <dd>
                ${run.rule_set.code} v${String(run.rule_set.version)}:
                ${run.rule_set.name}${
                  run.rule_set_override_reason
                    ? html`<div class="text-muted">Chosen instead of the default: ${run.rule_set_override_reason}</div>`
                    : null
                }
              </dd>
              <dt>Prepared by</dt>
              <dd>${run.created_by?.display_name ?? ''}, ${formatDateTime(run.created_at)}</dd>
              ${
                run.submitted_by
                  ? html`<dt>Submitted by</dt>
                      <dd>${run.submitted_by.display_name}, ${formatDateTime(run.submitted_at)}</dd>`
                  : null
              }
              ${
                run.approved_by
                  ? html`<dt>Approved by</dt>
                      <dd>${run.approved_by.display_name}, ${formatDateTime(run.approved_at)}</dd>`
                  : null
              }
              ${
                run.released_by
                  ? html`<dt>Released by</dt>
                      <dd>${run.released_by.display_name}, ${formatDateTime(run.released_at)}</dd>`
                  : null
              }
            </dl>`,
        );
        const list = actionsFor(run.status, deps.session, run.may_decide !== false);
        actions.replaceChildren(
          html`${list.map((a) =>
            a === 'print'
              ? html`<a class="btn btn--primary" href="/payroll/runs/${run.id}/payslips">Print payslips</a>`
              : html`<button type="button" class="btn ${ACTION_LABELS[a][1]}" data-action="${a}">
                  ${ACTION_LABELS[a][0]}
                </button>`,
          )}`,
        );
        actions.hidden = list.length === 0;
      };

      /** @param {any} e */
      const statusCell = (e) =>
        html`${statusTag(ENTRY_STATUS, e.status)}${
          e.warnings?.length
            ? html` <span class="payroll-grid__sub"
                >${`${e.warnings.length} warning${e.warnings.length > 1 ? 's' : ''}`}</span
              >`
            : null
        }`;

      const renderGrid = () => {
        const editable = canEditEntries();
        const rows = entries.length;
        active = [Math.min(active[0], Math.max(rows - 1, 0)), active[1]];
        const table = html`<div class="payroll-grid-wrap" role="region" aria-label="Pay entries grid" tabindex="-1">
          <table
            class="table payroll-grid"
            role="grid"
            aria-label="${`Pay entries for ${run.period.code}`}"
            aria-rowcount="${String(rows + 2)}"
          >
            <thead>
              <tr>
                <th scope="col">Employee</th>
                ${HOURS.map(([, label]) => html`<th scope="col" class="align-end">${label}</th>`)}
                ${AMOUNTS.map(([, label]) => html`<th scope="col" class="align-end">${label}</th>`)}
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Open</span></th>
              </tr>
            </thead>
            <tbody>
              ${entries.map(
                (e, r) =>
                  html`<tr data-row="${String(r)}">
                    <td role="gridcell" data-cell="${`${r}:0`}" tabindex="-1">
                      <div class="payroll-grid__name">
                        <span>${e.employee.name}</span>
                        <span class="payroll-grid__sub">${e.employee.employee_no} · ${e.employee.department}</span>
                      </div>
                    </td>
                    ${HOURS.map(
                      ([key, label], i) =>
                        html`<td role="gridcell" class="align-end">
                          ${
                            editable
                              ? html`<input
                                  class="input payroll-hours"
                                  data-cell="${`${r}:${i + 1}`}"
                                  data-hours="${key}"
                                  tabindex="-1"
                                  inputmode="decimal"
                                  autocomplete="off"
                                  aria-label="${`${label}, ${e.employee.name}`}"
                                  value="${hoursText(e.inputs[key])}"
                                />`
                              : html`<span data-cell="${`${r}:${i + 1}`}" tabindex="-1"
                                  >${hoursText(e.inputs[key])}</span
                                >`
                          }
                        </td>`,
                    )}
                    ${AMOUNTS.map(
                      ([key], i) =>
                        html`<td role="gridcell" class="align-end" data-cell="${`${r}:${i + 4}`}" tabindex="-1">
                          ${peso(e.results[key])}
                        </td>`,
                    )}
                    <td role="gridcell" data-cell="${`${r}:12`}" tabindex="-1" data-status>${statusCell(e)}</td>
                    <td role="gridcell">
                      <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        data-cell="${`${r}:13`}"
                        tabindex="-1"
                        data-open="${e.id}"
                      >
                        Open<span class="visually-hidden">${` ${e.employee.name}`}</span>
                      </button>
                    </td>
                  </tr>`,
              )}
            </tbody>
            <tfoot>
              <tr>
                <td>Run totals</td>
                <td colspan="3"></td>
                <td class="align-end">${peso(run.totals.gross_centavos)}</td>
                <td colspan="6" class="align-end">Deductions ${peso(run.totals.deductions_centavos)}</td>
                <td class="align-end">${peso(run.totals.net_centavos)}</td>
                <td colspan="2"></td>
              </tr>
            </tfoot>
          </table>
        </div>`;
        gridHost.replaceChildren(table);
        const stop = cellAt(active);
        stop?.setAttribute('tabindex', '0');

        cards.replaceChildren(
          html`${entries.map(
            (e) =>
              html`<li class="payroll-card">
                <div class="payroll-card__head">
                  <span class="payroll-card__name">${e.employee.name}</span>
                  ${statusCell(e)}
                </div>
                <span class="payroll-grid__sub">${e.employee.employee_no} · ${e.employee.department}</span>
                <dl class="detail-list">
                  <dt>Gross</dt>
                  <dd>${peso(e.results.gross_centavos)}</dd>
                  <dt>Deductions</dt>
                  <dd>${peso(e.results.total_deductions_centavos)}</dd>
                  <dt>Net</dt>
                  <dd>${peso(e.results.net_centavos)}</dd>
                </dl>
                <button type="button" class="btn btn--neutral" data-open="${e.id}">
                  ${editable ? 'Edit' : 'View'}<span class="visually-hidden">${` ${e.employee.name}`}</span>
                </button>
              </li>`,
          )}`,
        );
      };

      /** @param {[number, number]} at */
      const cellAt = ([r, c]) => /** @type {HTMLElement | null} */ (gridHost.querySelector(`[data-cell="${r}:${c}"]`));

      /** @param {[number, number]} at */
      const focusCell = (at) => {
        const next = cellAt(at);
        if (!next) return;
        cellAt(active)?.setAttribute('tabindex', '-1');
        active = at;
        next.setAttribute('tabindex', '0');
        next.focus();
        if (next instanceof HTMLInputElement) next.select();
      };

      const load = async () => {
        const query = {
          ...(state.q ? { q: state.q } : {}),
          ...(state.status ? { filter: { status: state.status } } : {}),
          page: { number: state.page, size: state.size },
        };
        const result = await deps.api.get(`/payroll/runs/${id}`, { query });
        if (mine !== generation) return;
        run = result.data;
        entries = run.entries?.data ?? [];
        const total = run.entries?.meta?.page?.total ?? entries.length;
        count.textContent = `${total} ${total === 1 ? 'entry' : 'entries'}${state.q || state.status ? ' match' : ''}.`;
        pager.hidden = total <= state.size;
        pager.setAttribute('page', String(state.page));
        pager.setAttribute('size', String(state.size));
        pager.setAttribute('total', String(total));
        renderHeader();
        renderGrid();
      };

      /** Refreshes only the summary and actions after an inline edit, keeping grid focus. */
      const refreshHeader = async () => {
        const result = await deps.api.get(`/payroll/runs/${id}`, { query: { page: { number: 1, size: 1 } } });
        run = { ...result.data, entries: run.entries };
        renderHeader();
      };

      try {
        await load();
      } catch (error) {
        container.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
        return;
      }
      container.replaceChildren(shell);

      const open = (/** @type {string} */ entryId) =>
        void openEntryDrawer(deps, {
          runId: id,
          entryId,
          editable: canEditEntries(),
          onSaved: () =>
            void load()
              .then(() => refocus(entryId))
              .catch((error) => showAlert(alert, errorText(error))),
        });

      /**
       * After a save the grid is drawn again, so the drawer's opener is gone: put focus back on this entry's button
       * (the grid's or the card's, whichever shows) instead of leaving it on the page body.
       * @param {string} entryId
       */
      const refocus = (entryId) => {
        if (document.activeElement && document.activeElement !== document.body) return;
        const buttons = /** @type {HTMLElement[]} */ (
          Array.from(container.querySelectorAll(`[data-open="${CSS.escape(entryId)}"]`))
        );
        const button = buttons.find((b) => b.offsetParent !== null) ?? buttons[0];
        if (!button) return;
        if (button.hasAttribute('data-cell')) {
          const [r, c] = /** @type {string} */ (button.getAttribute('data-cell')).split(':').map(Number);
          focusCell([r, c]);
        } else {
          button.focus();
        }
      };

      /** @param {HTMLInputElement} input */
      const saveHours = async (input) => {
        const r = Number(input.closest('tr')?.getAttribute('data-row'));
        const entry = entries[r];
        const key = /** @type {string} */ (input.dataset.hours);
        const hours = parseHours(input.value);
        if (hours === null) {
          input.setAttribute('aria-invalid', 'true');
          showAlert(alert, `Enter hours from 0 to 999.99 for ${entry.employee.name}.`);
          return;
        }
        input.removeAttribute('aria-invalid');
        if (hours === entry.inputs[key]) return;
        try {
          const saved = (
            await deps.api.patch(`/payroll/runs/${id}/entries/${entry.id}`, { [key]: hours }, { ifMatch: entry.etag })
          ).data;
          entries[r] = { ...entry, ...saved };
          input.value = hoursText(hours);
          const cell = input.closest('tr')?.querySelector('[data-status]');
          cell?.replaceChildren(statusCell(entries[r]));
          announce(`Saved. ${entry.employee.name}'s entry needs computing.`);
          showAlert(alert, '');
          await refreshHeader();
        } catch (error) {
          input.value = hoursText(entry.inputs[key]);
          showAlert(alert, errorText(error));
        }
      };

      gridHost.addEventListener('focusin', (event) => {
        const target = /** @type {HTMLElement} */ (event.target);
        const at = target.getAttribute('data-cell');
        if (!at) return;
        const [r, c] = at.split(':').map(Number);
        if (r === active[0] && c === active[1]) return;
        cellAt(active)?.setAttribute('tabindex', '-1');
        active = [r, c];
        target.setAttribute('tabindex', '0');
      });
      gridHost.addEventListener('change', (event) => {
        const input = /** @type {HTMLElement} */ (event.target);
        if (input instanceof HTMLInputElement && input.dataset.hours) void saveHours(input);
      });
      gridHost.addEventListener('keydown', (event) => {
        const target = /** @type {HTMLElement} */ (event.target);
        if (!target.hasAttribute('data-cell')) return;
        const input = target instanceof HTMLInputElement ? target : null;
        if (event.key === 'Escape' && input) {
          const r = Number(input.closest('tr')?.getAttribute('data-row'));
          input.value = hoursText(entries[r].inputs[/** @type {string} */ (input.dataset.hours)]);
          input.removeAttribute('aria-invalid');
          event.preventDefault();
          return;
        }
        if (event.key === 'Enter') {
          event.preventDefault();
          if (input) {
            input.dispatchEvent(new Event('change', { bubbles: true }));
            const next = moveIn('ArrowDown', active, [entries.length, 14]);
            if (next) focusCell(next);
          } else {
            const r = active[0];
            if (entries[r]) open(entries[r].id);
          }
          return;
        }
        if (input && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
          const atStart = input.selectionStart === 0 && input.selectionEnd === 0;
          const atEnd = input.selectionStart === input.value.length;
          const whole = input.selectionStart === 0 && input.selectionEnd === input.value.length;
          if (!whole && ((event.key === 'ArrowLeft' && !atStart) || (event.key === 'ArrowRight' && !atEnd))) return;
        }
        if (input && (event.key === 'Home' || event.key === 'End') && !event.ctrlKey) return;
        const next = moveIn(event.key, active, [entries.length, 14], event.ctrlKey || event.metaKey);
        if (!next) return;
        event.preventDefault();
        focusCell(next);
      });
      container.addEventListener('click', (event) => {
        const button = /** @type {HTMLElement} */ (event.target).closest('[data-open]');
        if (button) open(/** @type {string} */ (button.getAttribute('data-open')));
      });

      /** @param {string} action */
      const act = async (action) => {
        showAlert(alert, '');
        const base = `/payroll/runs/${id}`;
        try {
          if (action === 'compute') {
            await deps.api.post(`${base}/compute`, {});
            toast.show({ message: 'Computed every entry.', tone: 'success' });
          } else if (action === 'sync') {
            const result = await deps.api.post(`${base}/sync-entries`, {});
            const added = result.meta?.added ?? 0;
            toast.show(
              added
                ? { message: `${added} employees added.`, tone: 'success' }
                : {
                    message: `No new employees to add. ${whoRunTakes(run)}`,
                    tone: 'info',
                    timeout: 10000,
                  },
            );
          } else if (action === 'submit') {
            await deps.api.post(`${base}/submit`, {});
            toast.show({ message: 'Submitted for approval.', tone: 'success' });
          } else if (action === 'approve') {
            await deps.api.post(`${base}/approve`, {}, { idempotent: true });
            toast.show({ message: 'Approved.', tone: 'success' });
          } else if (action === 'reject') {
            const reason = await askReason({
              title: 'Reject this pay run?',
              body: 'It goes back to draft so the payroll officer can correct it.',
              confirmLabel: 'Reject',
              danger: true,
            });
            if (reason === null) return;
            await deps.api.post(`${base}/reject`, { reason });
            toast.show({ message: 'Rejected and returned to draft.', tone: 'success' });
          } else if (action === 'release') {
            const ok = await confirm({
              title: 'Release the payslips?',
              body: `This posts loan deductions and publishes ${run.headcount} payslips to employees. A released run can't be changed.`,
              confirmLabel: 'Release',
            });
            if (!ok) return;
            await deps.api.post(`${base}/release`, {}, { idempotent: true });
            toast.show({ message: 'Released. Employees can now see their payslips.', tone: 'success' });
          }
          announce(`${ACTION_LABELS[action][0]} done.`);
          await load();
        } catch (error) {
          showAlert(alert, errorText(error));
          await load().catch(() => {});
        }
      };
      actions.addEventListener('click', (event) => {
        const button = /** @type {HTMLButtonElement | null} */ (
          /** @type {HTMLElement} */ (event.target).closest('[data-action]')
        );
        if (!button || button.disabled) return;
        button.disabled = true;
        void act(/** @type {string} */ (button.dataset.action)).finally(() => {
          button.disabled = false;
        });
      });

      let searchTimer = /** @type {ReturnType<typeof setTimeout> | undefined} */ (undefined);
      const applyFilters = () => {
        const data = new FormData(filters);
        state.q = String(data.get('q') ?? '').trim();
        state.status = String(data.get('status') ?? '');
        state.page = 1;
        void load().catch((error) => showAlert(alert, errorText(error)));
      };
      filters.addEventListener('submit', (event) => {
        event.preventDefault();
        clearTimeout(searchTimer);
        applyFilters();
      });
      filters.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 300);
      });
      pager.addEventListener('app-page-change', (event) => {
        const { page, size } = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
        Object.assign(state, { page, size });
        void load().catch((error) => showAlert(alert, errorText(error)));
      });
    },
    destroy() {
      generation++;
    },
  };
}

export default createRunPage();
