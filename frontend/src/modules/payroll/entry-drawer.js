// @ts-check
/**
 * The entry drawer (spec 10 §4.1): every input of one pay entry — rates (a change needs a reason), hours, this
 * period's loan and savings deductions, itemized other deductions and adjustments — beside the full breakdown.
 * Typing runs a live preview (`POST /payroll/preview` with `entry_id`, debounced 300 ms) that saves nothing; Save
 * sends a PATCH with `If-Match`, after which the entry and the run are back to DRAFT until computed (ADR 034 item 4).
 */
import { html } from '../../core/html.js';
import { ApiError } from '../../core/errors.js';
import '../../components/app-drawer.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import { announce } from '../../core/a11y.js';
import {
  ENTRY_STATUS,
  amountText,
  breakdown,
  errorText,
  formAlert,
  hoursText,
  parseHours,
  peso,
  readAmount,
  showAlert,
  statusTag,
  totalRows,
  warningList,
} from './shared.js';

/** @typedef {import('./deps.js').PayrollDeps} PayrollDeps */

export const PREVIEW_DELAY_MS = 300;

const PAY = /** @type {const} */ ([
  ['basic', 'Basic'],
  ['honorarium', 'Honorarium'],
  ['other', 'Other income'],
]);

/**
 * Maps an API field key to the drawer control's name.
 * @param {string} key
 */
export function controlFor(key) {
  const pay = /^(basic|honorarium|other)_(rate|hours)_(centavos|x100)$/.exec(key);
  if (pay) return `${pay[1]}_${pay[2]}`;
  const line = /^(loans|other_deductions|adjustments)\.(\d+)\.(\w+)$/.exec(key);
  if (line) {
    const prefix = { loans: 'loan', other_deductions: 'other', adjustments: 'adj' }[line[1]];
    const field = { amount_centavos: 'amount', loan_id: 'amount', reference_entry_id: 'label' }[line[3]] ?? line[3];
    return `${prefix}_${field}_${line[2]}`;
  }
  return key;
}

/**
 * @param {string} name
 * @param {string} value
 * @param {{ label: string, hint?: string, mode?: string, disabled?: boolean }} o
 */
function textField(name, value, { label, hint, mode = 'decimal' }) {
  return html`<app-form-field label="${label}" hint="${hint ?? ''}">
    <input class="input" name="${name}" value="${value}" inputmode="${mode}" autocomplete="off" />
  </app-form-field>`;
}

/**
 * Sets each select from its `data-value`, and disables every control when read-only.
 * @param {ParentNode} root
 * @param {boolean} disabled
 */
function settle(root, disabled) {
  for (const select of root.querySelectorAll('select[data-value]')) {
    /** @type {HTMLSelectElement} */ (select).value = select.getAttribute('data-value') ?? '';
  }
  if (disabled) {
    for (const control of root.querySelectorAll('input, select, textarea')) {
      /** @type {HTMLInputElement} */ (control).disabled = true;
    }
  }
}

/**
 * Opens the drawer for one entry.
 * @param {PayrollDeps} deps
 * @param {{ runId: string, entryId: string, editable: boolean, onSaved?: (entry: any) => void }} options
 */
export async function openEntryDrawer(deps, { runId, entryId, editable, onSaved }) {
  const drawer = /** @type {import('../../components/app-drawer.js').AppDrawer} */ (
    html`<app-drawer heading="Pay entry"></app-drawer>`.firstElementChild
  );
  document.body.append(drawer);
  drawer.addEventListener('app-drawer-close', () => drawer.remove(), { once: true });
  drawer.body.replaceChildren(html`<p class="text-muted" role="status">Loading the entry…</p>`);
  drawer.open();

  /** @type {any} */
  let entry;
  try {
    entry = (await deps.api.get(`/payroll/runs/${runId}/entries/${entryId}`)).data;
  } catch (error) {
    drawer.body.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
    return drawer;
  }
  drawer.setAttribute('heading', `${entry.employee.name} (${entry.employee.employee_no})`);
  render(deps, drawer, runId, entry, editable, onSaved);
  return drawer;
}

/**
 * @param {PayrollDeps} deps
 * @param {HTMLElement & { body: HTMLElement, close: () => void }} drawer
 * @param {string} runId
 * @param {any} entry
 * @param {boolean} editable
 * @param {((entry: any) => void) | undefined} onSaved
 */
function render(deps, drawer, runId, entry, editable, onSaved) {
  const disabled = !editable;
  const labels = /** @type {Record<string, string>} */ (
    entry.other_deduction_labels ?? {
      OTHER_1: 'Other 1',
      OTHER_2: 'Other 2',
      OTHER_3: 'Other 3',
      OTHER_4: 'Other 4',
    }
  );
  const lines = /** @type {any[]} */ (entry.lines ?? []);
  const loans = lines.filter((l) => (l.kind === 'loan' || l.kind === 'savings') && l.loan_id);
  const inputs = entry.inputs;

  const otherRow = (/** @type {any} */ l, /** @type {number} */ i) =>
    html`<div class="payroll-line" data-other-row>
      <app-form-field label="Category">
        <select class="select" name="other_code_${String(i)}" data-value="${l.code ?? 'OTHER_1'}">
          ${Object.entries(labels).map(([code, label]) => html`<option value="${code}">${label}</option>`)}
        </select>
      </app-form-field>
      ${textField(`other_amount_${i}`, l.amount_centavos ? amountText(l.amount_centavos) : '', { label: 'Amount (₱)', disabled })}
      <app-form-field label="Note">
        <input
          class="input"
          name="other_note_${String(i)}"
          value="${l.note ?? ''}"
          maxlength="255"
          autocomplete="off"
        />
      </app-form-field>
      ${editable ? html`<button type="button" class="btn btn--ghost" data-remove>Remove<span class="visually-hidden"> this deduction</span></button>` : html`<span></span>`}
    </div>`;
  const adjustmentRow = (/** @type {any} */ l, /** @type {number} */ i) =>
    html`<div class="payroll-line" data-adj-row data-reference="${l.reference_entry_id ?? ''}">
      <app-form-field label="Description">
        <input
          class="input"
          name="adj_label_${String(i)}"
          value="${l.label ?? ''}"
          maxlength="100"
          autocomplete="off"
        />
      </app-form-field>
      ${textField(`adj_amount_${i}`, l.amount_centavos ? amountText(l.amount_centavos) : '', {
        label: 'Amount (₱)',
        hint: 'Use a minus sign to take pay back.',
        disabled,
      })}
      <app-form-field label="Note">
        <input class="input" name="adj_note_${String(i)}" value="${l.note ?? ''}" maxlength="255" autocomplete="off" />
      </app-form-field>
      ${editable ? html`<button type="button" class="btn btn--ghost" data-remove>Remove<span class="visually-hidden"> this adjustment</span></button>` : html`<span></span>`}
    </div>`;

  // The breakdown is a plain section, not a labelled region: Firefox's page process crashed computing the name of a
  // region inside this modal drawer (Spec 10 e2e). Its h2 still marks it for screen readers.
  const fragment = html`<div class="stack">
    <div class="tag-row">
      ${statusTag(ENTRY_STATUS, entry.status)}
      <span class="text-muted">${entry.employee.department} · ${entry.employee.position}</span>
    </div>
    ${editable ? null : html`<p class="alert alert--info">This entry can't be changed now. Only a draft or computed run can be edited, by a payroll officer.</p>`}
    ${formAlert()}
    <div class="payroll-entry">
      <form class="stack" novalidate data-entry-form>
        <fieldset class="payroll-fieldset">
          <legend>Pay and hours</legend>
          ${PAY.map(
            ([key, label]) =>
              html`<div class="payroll-pair">
                ${textField(`${key}_rate`, amountText(inputs[`${key}_rate_centavos`]), { label: `${label} rate per hour (₱)`, disabled })}
                ${textField(`${key}_hours`, hoursText(inputs[`${key}_hours_x100`]), { label: `${label} hours`, disabled })}
              </div>`,
          )}
          <app-form-field
            label="Reason for a rate change"
            hint="Needed only when you change a rate. Shown on the payslip line."
          >
            <textarea class="textarea" name="rate_change_reason" maxlength="255"></textarea>
          </app-form-field>
        </fieldset>
        <fieldset class="payroll-fieldset">
          <legend>Loans and savings this period</legend>
          ${
            loans.length === 0
              ? html`<p class="text-muted">No loan or savings deductions this period.</p>`
              : loans.map(
                  (l, i) =>
                    html`<div
                      class="payroll-pair"
                      data-loan-row
                      data-loan-id="${l.loan_id}"
                      data-code="${l.code}"
                      data-label="${l.label}"
                    >
                      ${textField(`loan_amount_${i}`, amountText(l.amount_centavos), { label: `${l.label} (₱)`, disabled })}
                      <app-form-field label="Reason for a change" hint="Needed when you change the amount.">
                        <input class="input" name="loan_reason_${String(i)}" maxlength="255" autocomplete="off" />
                      </app-form-field>
                    </div>`,
                )
          }
        </fieldset>
        <fieldset class="payroll-fieldset">
          <legend>Other deductions</legend>
          <div class="stack" data-others>${lines.filter((l) => l.kind === 'other').map(otherRow)}</div>
          ${editable ? html`<div><button type="button" class="btn btn--neutral" data-add-other>Add other deduction</button></div>` : null}
        </fieldset>
        <fieldset class="payroll-fieldset">
          <legend>Adjustments</legend>
          <div class="stack" data-adjustments>${lines.filter((l) => l.kind === 'adjustment').map(adjustmentRow)}</div>
          ${editable ? html`<div><button type="button" class="btn btn--neutral" data-add-adj>Add adjustment</button></div>` : null}
        </fieldset>
        ${
          editable
            ? html`<div class="btn-row">
                <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
                <button type="submit" class="btn btn--primary">Save entry</button>
              </div>`
            : null
        }
      </form>
      <section class="stack">
        <h2 class="card__title" id="entry-breakdown-title">Breakdown</h2>
        <p class="text-muted" role="status" data-preview-status>
          ${entry.status === 'draft' ? 'Not computed yet. Change any input to preview.' : 'As last computed.'}
        </p>
        <div data-warnings>${warningList(entry.warnings)}</div>
        <div data-breakdown>${breakdown(lines, totalRows(entry.results))}</div>
      </section>
    </div>
  </div>`;
  settle(fragment, disabled);
  drawer.body.replaceChildren(fragment);

  const form = /** @type {HTMLFormElement} */ (drawer.body.querySelector('[data-entry-form]'));
  const alert = /** @type {HTMLElement} */ (drawer.body.querySelector('[data-form-alert]'));
  const status = /** @type {HTMLElement} */ (drawer.body.querySelector('[data-preview-status]'));
  const target = /** @type {HTMLElement} */ (drawer.body.querySelector('[data-breakdown]'));
  const warnings = /** @type {HTMLElement} */ (drawer.body.querySelector('[data-warnings]'));
  if (!editable) return;

  const value = (/** @type {string} */ name) =>
    /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name))?.value ?? '';

  /** Reads every control; `errors` maps control names to messages. */
  const read = () => {
    /** @type {Record<string, string>} */
    const errors = {};
    /** @type {Record<string, any>} */
    const pay = {};
    for (const [key] of PAY) {
      const rate = readAmount(value(`${key}_rate`));
      if (rate.error) errors[`${key}_rate`] = rate.error;
      else pay[`${key}_rate_centavos`] = rate.centavos;
      const hours = parseHours(value(`${key}_hours`));
      if (hours === null) errors[`${key}_hours`] = 'Enter hours from 0 to 999.99, at most 2 decimals.';
      else pay[`${key}_hours_x100`] = hours;
    }
    /** @type {any[]} */
    const loanLines = [];
    form.querySelectorAll('[data-loan-row]').forEach((row, i) => {
      const amount = readAmount(value(`loan_amount_${i}`));
      if (amount.error) errors[`loan_amount_${i}`] = amount.error;
      const el = /** @type {HTMLElement} */ (row);
      loanLines.push({
        loan_id: el.dataset.loanId,
        code: el.dataset.code,
        label: el.dataset.label,
        savings: loans[i]?.kind === 'savings',
        amount_centavos: amount.centavos ?? 0,
        reason: value(`loan_reason_${i}`).trim(),
      });
    });
    /** @type {any[]} */
    const others = [];
    form.querySelectorAll('[data-other-row]').forEach((_row, i) => {
      const amount = readAmount(value(`other_amount_${i}`), { required: true });
      if (amount.error) errors[`other_amount_${i}`] = amount.error;
      others.push({
        code: value(`other_code_${i}`),
        amount_centavos: amount.centavos ?? 0,
        note: value(`other_note_${i}`).trim() || null,
      });
    });
    /** @type {any[]} */
    const adjustments = [];
    form.querySelectorAll('[data-adj-row]').forEach((row, i) => {
      const label = value(`adj_label_${i}`).trim();
      const amount = readAmount(value(`adj_amount_${i}`), { allowNegative: true, required: true });
      if (!label) errors[`adj_label_${i}`] = 'Describe the adjustment.';
      if (amount.error) errors[`adj_amount_${i}`] = amount.error;
      else if (amount.centavos === 0) errors[`adj_amount_${i}`] = 'Enter an amount other than zero.';
      adjustments.push({
        label,
        amount_centavos: amount.centavos ?? 0,
        note: value(`adj_note_${i}`).trim() || null,
        reference_entry_id: /** @type {HTMLElement} */ (row).dataset.reference || null,
      });
    });
    return { errors, pay, loanLines, others, adjustments };
  };

  const clearErrors = () => {
    for (const f of form.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
  };
  /** @param {Record<string, string | string[]>} errors */
  const showErrors = (errors) => {
    const unmatched = [];
    let first = /** @type {HTMLElement | null} */ (null);
    for (const [key, messages] of Object.entries(errors)) {
      const control = form.querySelector(`[name="${CSS.escape(controlFor(key))}"]`);
      const field = control?.closest('app-form-field');
      const text = Array.isArray(messages) ? messages.join(' ') : messages;
      if (field) {
        field.setAttribute('error', text);
        first ??= /** @type {HTMLElement} */ (control);
      } else unmatched.push(text);
    }
    if (unmatched.length) showAlert(alert, unmatched.join(' '));
    else first?.focus();
  };

  let timer = /** @type {ReturnType<typeof setTimeout> | undefined} */ (undefined);
  let generation = 0;
  const preview = async () => {
    const { errors, pay, loanLines, others, adjustments } = read();
    if (Object.keys(errors).length) {
      status.textContent = 'Fix the highlighted amounts to see the breakdown.';
      return;
    }
    const mine = ++generation;
    const strip = (/** @type {any} */ l) => ({
      code: l.code,
      label: l.label,
      loan_id: l.loan_id,
      amount_centavos: l.amount_centavos,
    });
    try {
      const result = await deps.api.post('/payroll/preview', {
        entry_id: entry.id,
        inputs: {
          ...pay,
          loans: loanLines.filter((l) => !l.savings).map(strip),
          savings: loanLines.filter((l) => l.savings).map(strip),
          other_deductions: others.map(({ code, amount_centavos, note }) => ({ code, amount_centavos, note })),
          adjustments: adjustments.map(({ label, amount_centavos, note }) => ({ label, amount_centavos, note })),
        },
      });
      if (mine !== generation) return;
      const data = result.data;
      target.replaceChildren(breakdown(data.lines, totalRows(data.totals)));
      warnings.replaceChildren(warningList(data.warnings) ?? '');
      status.textContent = `Preview, not saved: net pay ${peso(data.totals.net_centavos)}.`;
    } catch (error) {
      if (mine === generation) status.textContent = `The preview failed: ${errorText(error)}`;
    }
  };
  const schedule = () => {
    clearTimeout(timer);
    timer = setTimeout(() => void preview(), PREVIEW_DELAY_MS);
  };
  form.addEventListener('input', schedule);
  form.addEventListener('change', schedule);

  /** Renumbers dynamic rows so control names stay `prefix_field_index`. @param {string} selector @param {string} prefix */
  const renumber = (selector, prefix) => {
    form.querySelectorAll(selector).forEach((row, i) => {
      for (const control of row.querySelectorAll('[name]')) {
        const name = /** @type {HTMLInputElement} */ (control).name;
        /** @type {HTMLInputElement} */ (control).name = name.replace(
          new RegExp(`^(${prefix}_\\w+?)_\\d+$`),
          `$1_${i}`,
        );
      }
    });
  };
  const others = /** @type {HTMLElement} */ (form.querySelector('[data-others]'));
  const adjustments = /** @type {HTMLElement} */ (form.querySelector('[data-adjustments]'));
  form.querySelector('[data-add-other]')?.addEventListener('click', () => {
    const count = others.querySelectorAll('[data-other-row]').length;
    const row = otherRow({ code: 'OTHER_1', amount_centavos: 0 }, count);
    settle(row, false);
    others.append(row);
    /** @type {HTMLElement | null} */ (others.lastElementChild?.querySelector('select'))?.focus();
  });
  form.querySelector('[data-add-adj]')?.addEventListener('click', () => {
    const count = adjustments.querySelectorAll('[data-adj-row]').length;
    adjustments.append(adjustmentRow({ label: '', amount_centavos: 0 }, count));
    /** @type {HTMLElement | null} */ (adjustments.lastElementChild?.querySelector('input'))?.focus();
  });
  form.addEventListener('click', (event) => {
    const button = /** @type {HTMLElement} */ (event.target).closest('[data-remove]');
    if (!button) return;
    const row = button.closest('[data-other-row], [data-adj-row]');
    const list = row?.parentElement;
    row?.remove();
    renumber('[data-other-row]', 'other');
    renumber('[data-adj-row]', 'adj');
    /** @type {HTMLElement | null} */ (list?.parentElement?.querySelector('[data-add-other], [data-add-adj]'))?.focus();
    schedule();
  });
  form.querySelector('[data-cancel]')?.addEventListener('click', () => drawer.close());

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearTimeout(timer);
    clearErrors();
    showAlert(alert, '');
    const { errors, pay, loanLines, others: otherLines, adjustments: adjustmentLines } = read();
    if (Object.keys(errors).length) {
      showErrors(errors);
      return;
    }
    const reason = value('rate_change_reason').trim();
    const body = {
      ...pay,
      ...(reason ? { rate_change_reason: reason } : {}),
      loans: loanLines.map((l) => ({
        loan_id: l.loan_id,
        amount_centavos: l.amount_centavos,
        ...(l.reason ? { reason: l.reason } : {}),
      })),
      other_deductions: otherLines,
      adjustments: adjustmentLines,
    };
    const save = /** @type {HTMLButtonElement} */ (form.querySelector('button[type="submit"]'));
    save.disabled = true;
    try {
      const saved = (await deps.api.patch(`/payroll/runs/${runId}/entries/${entry.id}`, body, { ifMatch: entry.etag }))
        .data;
      toast.show({ message: `${saved.employee.name}'s entry saved. Compute the run to update it.`, tone: 'success' });
      announce(`${saved.employee.name}'s entry saved.`);
      onSaved?.(saved);
      drawer.close();
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors ?? {}).length > 0) showErrors(error.errors);
      else showAlert(alert, errorText(error));
    } finally {
      save.disabled = false;
    }
  });
}
