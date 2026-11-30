// @ts-check
/**
 * Audit log filters (spec 06 §2). Calendar dates are converted to a half-open UTC range in the
 * company time zone (date-range.js); the other fields pass through trimmed. Empty fields are
 * left out. The same filters drive the list (`filter[...]`) and the CSV export body.
 */
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import { AUDIT_MODULES, OUTCOMES, actionsFor } from './action-catalog.js';
import { dayRangeToUtc } from './date-range.js';

/**
 * @typedef {object} FilterState
 * @property {string} fromDate YYYY-MM-DD or ''
 * @property {string} toDate YYYY-MM-DD or ''
 * @property {string} actor
 * @property {string} module
 * @property {string} action
 * @property {string} subject_type
 * @property {string} subject_id
 * @property {string} outcome
 * @property {string} ip
 */

/** @typedef {{ from?: string, to?: string, actor?: string, module?: string, action?: string, subject_type?: string, subject_id?: string, outcome?: string, ip?: string }} ApiFilters */

/** @returns {FilterState} */
export function emptyFilters() {
  return {
    fromDate: '',
    toDate: '',
    actor: '',
    module: '',
    action: '',
    subject_type: '',
    subject_id: '',
    outcome: '',
    ip: '',
  };
}

const TEXT_KEYS = /** @type {const} */ (['actor', 'module', 'action', 'subject_type', 'subject_id', 'outcome', 'ip']);

/**
 * The API shape of the filters: ISO instants for the dates, empty values left out.
 * @param {FilterState} state
 * @param {string} timeZone
 * @returns {ApiFilters}
 */
export function toApiFilters(state, timeZone) {
  const { from, to } = dayRangeToUtc(state.fromDate, state.toDate, timeZone);
  /** @type {ApiFilters} */
  const out = {};
  if (from) out.from = from;
  if (to) out.to = to;
  for (const key of TEXT_KEYS) if (state[key]) out[key] = state[key];
  return out;
}

/** Which form field shows a server error key such as `filter.ip`, `filter[ip]` or `to`. */
/** @param {string} key */
function fieldForKey(key) {
  const name = key.replace(/^filter[.[]/, '').replace(/]$/, '');
  if (name === 'from') return 'from';
  if (name === 'to') return 'to';
  return /** @type {readonly string[]} */ (TEXT_KEYS).includes(name) ? name : null;
}

/**
 * @param {{ onApply: (state: FilterState) => void }} options
 */
export function createAuditFilters({ onApply }) {
  const fragment = html`<section class="card" aria-labelledby="audit-filters-title">
    <div class="card__head">
      <h2 class="card__title" id="audit-filters-title">
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-filter"></use></svg>Filters
      </h2>
    </div>
    <div class="card__body">
      <form class="audit-filters" data-audit-filters novalidate aria-labelledby="audit-filters-title">
        <div class="form-grid">
          <app-form-field label="From" hint="First day, in the company time zone.">
            <input class="input" type="date" name="from" />
          </app-form-field>
          <app-form-field label="To" hint="Last day, included.">
            <input class="input" type="date" name="to" />
          </app-form-field>
          <app-form-field label="Actor username">
            <input class="input" type="text" name="actor" autocomplete="off" spellcheck="false" maxlength="64" />
          </app-form-field>
          <app-form-field label="Outcome">
            <select class="select" name="outcome">
              <option value="">Any outcome</option>
              ${OUTCOMES.map((o) => html`<option value="${o}">${o.charAt(0).toUpperCase() + o.slice(1)}</option>`)}
            </select>
          </app-form-field>
          <app-form-field label="Module">
            <select class="select" name="module">
              <option value="">All modules</option>
              ${AUDIT_MODULES.map((m) => html`<option value="${m.module}">${m.label}</option>`)}
            </select>
          </app-form-field>
          <app-form-field label="Action">
            <select class="select" name="action"></select>
          </app-form-field>
          <app-form-field label="Subject type" hint="For example settings.company or user.">
            <input class="input" type="text" name="subject_type" autocomplete="off" spellcheck="false" maxlength="64" />
          </app-form-field>
          <app-form-field label="Subject ID">
            <input class="input" type="text" name="subject_id" autocomplete="off" spellcheck="false" maxlength="64" />
          </app-form-field>
          <app-form-field label="IP address">
            <input
              class="input"
              type="text"
              name="ip"
              autocomplete="off"
              spellcheck="false"
              inputmode="decimal"
              maxlength="45"
            />
          </app-form-field>
        </div>
        <div class="audit-filters__actions">
          <button type="submit" class="btn btn--primary">Apply filters</button>
          <button type="reset" class="btn btn--neutral">Clear filters</button>
        </div>
      </form>
    </div>
  </section>`;
  const element = /** @type {HTMLElement} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (element.querySelector('form'));
  const control = (/** @type {string} */ name) =>
    /** @type {HTMLInputElement | HTMLSelectElement} */ (form.querySelector(`[name="${name}"]`));
  const moduleSelect = /** @type {HTMLSelectElement} */ (control('module'));
  const actionSelect = /** @type {HTMLSelectElement} */ (control('action'));

  const fillActions = () => {
    const keep = actionSelect.value;
    const actions = actionsFor(moduleSelect.value);
    actionSelect.replaceChildren(
      html`<option value="">All actions</option>
        ${actions.map((a) => html`<option value="${a}">${a}</option>`)}`,
    );
    actionSelect.value = actions.includes(keep) ? keep : '';
  };
  fillActions();
  moduleSelect.addEventListener('change', fillActions);

  const clearErrors = () => {
    for (const host of form.querySelectorAll('app-form-field[error]')) host.removeAttribute('error');
  };

  /**
   * Shows messages on their fields; returns the messages no field could show.
   * @param {Record<string, string | string[]>} errors
   */
  const setErrors = (errors) => {
    clearErrors();
    /** @type {string[]} */
    const rest = [];
    /** @type {HTMLElement | null} */
    let first = null;
    for (const [key, messages] of Object.entries(errors)) {
      const text = (Array.isArray(messages) ? messages : [messages]).join(' ');
      const name = fieldForKey(key);
      const host = name ? control(name)?.closest('app-form-field') : null;
      if (!host) {
        rest.push(text);
        continue;
      }
      host.setAttribute('error', text);
      first ??= control(/** @type {string} */ (name));
    }
    first?.focus();
    return rest;
  };

  /** @returns {FilterState} */
  const read = () => {
    const state = emptyFilters();
    state.fromDate = control('from').value;
    state.toDate = control('to').value;
    for (const key of TEXT_KEYS) state[key] = control(key).value.trim();
    return state;
  };

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    clearErrors();
    const state = read();
    if (state.fromDate && state.toDate && state.toDate < state.fromDate) {
      setErrors({ to: 'The end date must be on or after the start date.' });
      return;
    }
    onApply(state);
  });
  form.addEventListener('reset', () => {
    clearErrors();
    // Let the browser reset the controls first, then refresh the dependent list and apply.
    setTimeout(() => {
      fillActions();
      onApply(emptyFilters());
    }, 0);
  });

  return { element, setErrors, clearErrors };
}
