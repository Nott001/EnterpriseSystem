// @ts-check
/**
 * /payroll/rule-sets/:id — one rule set version (spec 10 §4.3).
 *
 * - Everyone who may read it sees its tables. A draft shows the editor to `payroll.rules.manage`: Save sends a
 *   PATCH with If-Match; the bracket editor checks monotonicity as you type.
 * - Managers clone any version to a new draft (same code for the next version, or a new code), and activate a draft
 *   from an effective date (re-auth; the code's previous active version retires).
 * - The calculator sandbox tries inputs against this rule set through `POST /payroll/preview` (nothing saved).
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/payroll.css';
import { goTo, payrollDeps } from './deps.js';
import { readDefinition, ruleSetForm, ruleSetView } from './rule-set-editor.js';
import {
  PREPARE,
  RULES,
  RULE_SET_STATUS,
  breakdown,
  dateText,
  errorText,
  formAlert,
  formDialog,
  formatDateTime,
  pageHead,
  parseHours,
  peso,
  readAmount,
  showAlert,
  statusTag,
  totalRows,
  valueOf,
  warningList,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPayrollDeps} GetPayrollDeps */
/** @typedef {import('./deps.js').PayrollDeps} PayrollDeps */

/** @param {PayrollDeps} deps @param {any} ruleSet */
function cloneDialog(deps, ruleSet) {
  return formDialog({
    heading: `Clone ${ruleSet.code} v${ruleSet.version}`,
    saveLabel: 'Create draft',
    fields: html`<p>
        The draft copies every rule. Keep the code to make the next version of ${ruleSet.code}, or give a new code to
        start a separate rule set.
      </p>
      <app-form-field label="Code" hint="Capital letters, digits and _. Leave as is for the next version.">
        <input
          class="input"
          name="code"
          value="${ruleSet.code}"
          maxlength="32"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
        />
      </app-form-field>
      <app-form-field label="Name">
        <input class="input" name="name" value="${ruleSet.name}" maxlength="100" autocomplete="off" />
      </app-form-field>`,
    collect: (form) => cloneCollect(form, ruleSet),
    save: async (body) => (await deps.api.post('/payroll/rule-sets', body)).data,
  });
}

/**
 * @param {HTMLFormElement} form
 * @param {any} ruleSet
 * @returns {{ errors: Record<string, string> } | { body: Record<string, unknown> }}
 */
function cloneCollect(form, ruleSet) {
  const code = valueOf(form, 'code').toUpperCase();
  const name = valueOf(form, 'name');
  /** @type {Record<string, string>} */
  const errors = {};
  if (!/^[A-Z][A-Z0-9_]{0,31}$/.test(code))
    errors.code = 'Start with a capital letter; use capital letters, digits and _.';
  if (!name) errors.name = 'Enter a name.';
  return Object.keys(errors).length ? { errors } : { body: { from_id: ruleSet.id, code, name } };
}

/** @param {PayrollDeps} deps @param {any} ruleSet */
function activateDialog(deps, ruleSet) {
  return formDialog({
    heading: `Activate ${ruleSet.code} v${ruleSet.version}`,
    saveLabel: 'Activate',
    fields: html`<p>
        New runs whose period ends on or after this date use it. The currently active version of ${ruleSet.code}, if
        any, is retired. You may be asked for your password again.
      </p>
      <app-form-field label="Effective from" required>
        <input class="input" type="date" name="effective_from" />
      </app-form-field>`,
    collect: (form) => {
      const date = valueOf(form, 'effective_from');
      if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return { errors: { effective_from: 'Choose a date.' } };
      return { body: { effective_from: date } };
    },
    save: async (body) => (await deps.api.post(`/payroll/rule-sets/${ruleSet.id}/activate`, body)).data,
  });
}

/**
 * The calculator sandbox: hours and rates, an optional cut-off 2 context, and the breakdown.
 * @param {PayrollDeps} deps
 * @param {any} ruleSet
 */
export function sandbox(deps, ruleSet) {
  // Not a labelled region, like the entry drawer's breakdown: Firefox's page process crashed computing the name of a
  // region holding the live breakdown (Spec 10 e2e). The h2 still marks the section for screen readers.
  const fragment = html`<section class="card">
    <div class="card__body stack">
      <h2 class="card__title" id="sandbox-title">Calculator sandbox</h2>
      <p class="text-muted">Try pay against ${ruleSet.code} v${String(ruleSet.version)}. Nothing is saved.</p>
      <form class="stack" novalidate data-sandbox>
        <div class="payroll-pair">
          <app-form-field label="Basic rate per hour (₱)"
            ><input class="input" name="basic_rate" inputmode="decimal" autocomplete="off" value="500.00"
          /></app-form-field>
          <app-form-field label="Basic hours"
            ><input class="input" name="basic_hours" inputmode="decimal" autocomplete="off" value="88"
          /></app-form-field>
          <app-form-field label="Honorarium rate per hour (₱)"
            ><input class="input" name="honorarium_rate" inputmode="decimal" autocomplete="off"
          /></app-form-field>
          <app-form-field label="Honorarium hours"
            ><input class="input" name="honorarium_hours" inputmode="decimal" autocomplete="off"
          /></app-form-field>
        </div>
        <app-form-field label="Cut-off">
          <select class="select" name="cutoff_index">
            <option value="1">First cut-off of the month, or monthly</option>
            <option value="2">Second cut-off (trues up against the first)</option>
          </select>
        </app-form-field>
        <div class="payroll-pair" data-prior hidden>
          <app-form-field label="First cut-off gross (₱)"
            ><input class="input" name="prior_gross" inputmode="decimal" autocomplete="off"
          /></app-form-field>
          <app-form-field label="First cut-off basic (₱)"
            ><input class="input" name="prior_basic" inputmode="decimal" autocomplete="off"
          /></app-form-field>
          <app-form-field label="First cut-off SSS (₱)"
            ><input class="input" name="prior_sss" inputmode="decimal" autocomplete="off"
          /></app-form-field>
          <app-form-field label="First cut-off PhilHealth (₱)"
            ><input class="input" name="prior_philhealth" inputmode="decimal" autocomplete="off"
          /></app-form-field>
          <app-form-field label="First cut-off Pag-IBIG (₱)"
            ><input class="input" name="prior_pagibig" inputmode="decimal" autocomplete="off"
          /></app-form-field>
        </div>
        <div><button type="submit" class="btn btn--primary">Calculate</button></div>
      </form>
      <p class="text-muted" role="status" data-sandbox-status></p>
      <div data-sandbox-result></div>
    </div>
  </section>`;
  const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));
  const status = /** @type {HTMLElement} */ (fragment.querySelector('[data-sandbox-status]'));
  const result = /** @type {HTMLElement} */ (fragment.querySelector('[data-sandbox-result]'));
  const prior = /** @type {HTMLElement} */ (fragment.querySelector('[data-prior]'));
  /** @type {HTMLElement | null} */ (form.elements.namedItem('cutoff_index'))?.addEventListener('change', () => {
    prior.hidden = valueOf(form, 'cutoff_index') !== '2';
  });
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    for (const f of form.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
    /** @type {Record<string, string>} */
    const errors = {};
    const amount = (/** @type {string} */ n) => {
      const r = readAmount(valueOf(form, n));
      if (r.error) errors[n] = r.error;
      return r.centavos ?? 0;
    };
    const hours = (/** @type {string} */ n) => {
      const h = parseHours(valueOf(form, n));
      if (h === null) errors[n] = 'Enter hours from 0 to 999.99.';
      return h ?? 0;
    };
    const cutoff = Number(valueOf(form, 'cutoff_index'));
    const body = {
      rule_set_id: ruleSet.id,
      cutoff_index: cutoff,
      inputs: {
        basic_rate_centavos: amount('basic_rate'),
        basic_hours_x100: hours('basic_hours'),
        honorarium_rate_centavos: amount('honorarium_rate'),
        honorarium_hours_x100: hours('honorarium_hours'),
      },
      ...(cutoff === 2
        ? {
            prior_cutoff: {
              gross_centavos: amount('prior_gross'),
              basic_centavos: amount('prior_basic'),
              sss_centavos: amount('prior_sss'),
              philhealth_centavos: amount('prior_philhealth'),
              pagibig_centavos: amount('prior_pagibig'),
            },
          }
        : {}),
    };
    for (const [name, message] of Object.entries(errors)) {
      form.querySelector(`[name="${name}"]`)?.closest('app-form-field')?.setAttribute('error', message);
    }
    if (Object.keys(errors).length) {
      /** @type {HTMLElement | null} */ (form.querySelector(`[name="${Object.keys(errors)[0]}"]`))?.focus();
      return;
    }
    try {
      const data = (await deps.api.post('/payroll/preview', body)).data;
      result.replaceChildren(html`${warningList(data.warnings)}${breakdown(data.lines, totalRows(data.totals))}`);
      status.textContent = `Net pay ${peso(data.totals.net_centavos)}.`;
    } catch (error) {
      result.replaceChildren();
      status.textContent = errorText(error);
    }
  });
  return fragment;
}

/**
 * @param {GetPayrollDeps} [getDeps]
 * @returns {Page}
 */
export function createRuleSetPage(getDeps = payrollDeps) {
  return {
    title: 'Rule set',
    permission: 'payroll.rules.manage|reports.payroll|payroll.prepare|payroll.approve',
    async render(container, params = {}) {
      const deps = getDeps();
      const manage = deps.session.can(RULES);
      const canPreview = deps.session.can(`${PREPARE}|${RULES}`);
      container.replaceChildren(html`<p class="text-muted" role="status">Loading the rule set…</p>`);
      /** @type {any} */
      let ruleSet;
      try {
        ruleSet = (await deps.api.get(`/payroll/rule-sets/${String(params.id ?? '')}`)).data;
      } catch (error) {
        container.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
        return;
      }
      const editing = manage && ruleSet.editable;
      const fragment = html`${pageHead(
          `${ruleSet.code} v${ruleSet.version}`,
          html`<a class="btn btn--ghost" href="/payroll/rule-sets">All rule sets</a>
            ${manage ? html`<button type="button" class="btn btn--neutral" data-clone>Clone to draft</button>` : null}
            ${editing ? html`<button type="button" class="btn btn--primary" data-activate>Activate</button>` : null}`,
        )}
        <div class="tag-row">
          ${statusTag(RULE_SET_STATUS, ruleSet.status)}
          <span>${ruleSet.name}</span>
          ${ruleSet.in_use ? html`<span class="text-muted">Used by a pay run</span>` : null}
        </div>
        <dl class="detail-list">
          <dt>Effective from</dt>
          <dd>${ruleSet.effective_from ? dateText(ruleSet.effective_from) : 'Not active yet'}</dd>
          <dt>Created by</dt>
          <dd>${ruleSet.created_by?.display_name ?? ''}, ${formatDateTime(ruleSet.created_at)}</dd>
          ${
            ruleSet.activated_by
              ? html`<dt>Activated by</dt>
                  <dd>${ruleSet.activated_by.display_name}, ${formatDateTime(ruleSet.activated_at)}</dd>`
              : null
          }
        </dl>
        ${
          ruleSet.editable
            ? null
            : html`<p class="alert alert--info">Only drafts change. Clone this version to make a new draft.</p>`
        }
        ${formAlert()}
        <div data-rules></div>
        ${editing ? html`<div class="btn-row"><button type="button" class="btn btn--primary" data-save>Save draft</button></div>` : null}
        <div data-sandbox></div>`;
      const rules = /** @type {HTMLElement} */ (fragment.querySelector('[data-rules]'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      rules.replaceChildren(editing ? ruleSetForm(ruleSet) : ruleSetView(ruleSet.definition));
      if (canPreview)
        /** @type {HTMLElement} */ (fragment.querySelector('[data-sandbox]')).replaceChildren(sandbox(deps, ruleSet));
      container.replaceChildren(fragment);

      const form = /** @type {HTMLFormElement | null} */ (container.querySelector('[data-rule-form]'));
      /** @param {Record<string, string | string[]>} errors @param {boolean} focus */
      const showErrors = (errors, focus) => {
        if (!form) return;
        for (const f of form.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
        const unmatched = [];
        let first = /** @type {HTMLElement | null} */ (null);
        for (const [key, messages] of Object.entries(errors)) {
          const control = form.querySelector(`[name="${CSS.escape(key)}"]`);
          const text = Array.isArray(messages) ? messages.join(' ') : messages;
          const field = control?.closest('app-form-field');
          if (field) {
            field.setAttribute('error', text);
            first ??= /** @type {HTMLElement} */ (control);
          } else unmatched.push(text);
        }
        if (!focus) return;
        if (unmatched.length) showAlert(alert, unmatched.join(' '));
        else first?.focus();
      };
      if (form) {
        let timer = /** @type {ReturnType<typeof setTimeout> | undefined} */ (undefined);
        form.addEventListener('input', () => {
          clearTimeout(timer);
          timer = setTimeout(() => {
            const { errors } = readDefinition(form);
            const bracketErrors = Object.fromEntries(Object.entries(errors).filter(([k]) => k.startsWith('tax.table')));
            showErrors(bracketErrors, false);
          }, 300);
        });
        form.addEventListener('submit', (event) => event.preventDefault());
      }

      container.querySelector('[data-save]')?.addEventListener('click', async () => {
        if (!form) return;
        showAlert(alert, '');
        const { errors, name, definition } = readDefinition(form);
        if (Object.keys(errors).length) {
          showErrors(errors, true);
          return;
        }
        try {
          ruleSet = (
            await deps.api.patch(`/payroll/rule-sets/${ruleSet.id}`, { name, definition }, { ifMatch: ruleSet.etag })
          ).data;
          showErrors({}, false);
          toast.show({ message: 'Draft saved.', tone: 'success' });
          announce('Draft saved.');
        } catch (error) {
          if (error instanceof ApiError && Object.keys(error.errors ?? {}).length) showErrors(error.errors, true);
          else showAlert(alert, errorText(error));
        }
      });
      container.querySelector('[data-clone]')?.addEventListener('click', async () => {
        const draft = await cloneDialog(deps, ruleSet);
        if (!draft) return;
        toast.show({ message: `Draft ${draft.code} v${draft.version} created.`, tone: 'success' });
        goTo(deps, `/payroll/rule-sets/${draft.id}`);
      });
      container.querySelector('[data-activate]')?.addEventListener('click', async () => {
        const active = await activateDialog(deps, ruleSet);
        if (!active) return;
        toast.show({ message: `${active.code} v${active.version} is active.`, tone: 'success' });
        await this.render(container, params);
      });
    },
  };
}

export default createRuleSetPage();
