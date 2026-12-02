// @ts-check
/**
 * Schema-driven settings fields (spec 06 §2). One `app-form-field` per key of a group:
 *
 * - `int` → number input with the schema's min and max (and a hint naming them); an int key ending in
 *   `_centavos` is an amount: an <app-money-input> in pesos (spec 09 `pos.variance_threshold_centavos`);
 * - `bool` → a checkbox;
 * - `enum` → a select of the allowed values;
 * - `string` → an input with `maxlength`, or a textarea when the limit is over 200 characters
 *   (except the one-line keys in `SINGLE_LINE`, such as the contact email);
 * - `json` role list (`security.mfa_extra_roles`) → a checkbox per role. Roles that always need
 *   MFA (seeded `requires_mfa`, not in the allowed list) are ticked, disabled and marked
 *   "Always required"; they carry no `name`, so they are never sent.
 * - `read_only` keys (`company.logo_key`) get no field; the logo control owns that one.
 *
 * Later specs reuse this for their own module settings: add labels to `LABELS`.
 */
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';
import '../../components/app-form-field.js';
import '../../components/app-money-input.js';

/**
 * @typedef {object} SchemaKey
 * @property {string} key
 * @property {'int' | 'bool' | 'string' | 'enum' | 'json'} type
 * @property {number | null} [min]
 * @property {number | null} [max]
 * @property {unknown[] | null} [allowed]
 * @property {unknown} [default]
 * @property {boolean} [read_only]
 */

/** @typedef {{ code: string, name: string, requires_mfa?: boolean }} RoleInfo */

/** Field labels and hints by key. */
/** @type {Record<string, { label: string, hint?: string }>} */
const LABELS = {
  legal_name: { label: 'Legal name', hint: 'As registered with the BIR. Printed on receipts.' },
  trade_name: { label: 'Trade name' },
  address: { label: 'Address' },
  tin: { label: 'TIN', hint: '9 or 12 digits. Spaces and dashes are removed.' },
  contact_email: { label: 'Contact email' },
  contact_phone: { label: 'Contact phone' },
  receipt_header: { label: 'Receipt header' },
  receipt_footer: { label: 'Receipt footer' },
  timezone: { label: 'Time zone' },
  date_format: { label: 'Date format' },
  currency_display: { label: 'Currency display' },
  idle_minutes: { label: 'Idle timeout (minutes)', hint: 'Signs a user out after this long without activity.' },
  cashier_idle_minutes: { label: 'Cashier idle timeout (minutes)' },
  absolute_hours: { label: 'Maximum session length (hours)' },
  lockout_threshold: { label: 'Failed sign-ins before lockout' },
  password_min_length: { label: 'Minimum password length' },
  mfa_extra_roles: { label: 'Roles that must use two-step verification' },
  dpo_name: { label: 'Data Protection Officer name' },
  dpo_contact: { label: 'Data Protection Officer contact' },
  npc_registration_no: { label: 'NPC registration number' },
  number_pattern: {
    label: 'Employee number pattern',
    hint: 'Capital letters, digits, -, _ and /, with {YYYY} or {YY} for the year and one {seq:N} (N from 3 to 6). For example EMP-{YYYY}-{seq:4}.',
  },
  min_hire_age: { label: 'Minimum age at hire', hint: 'In years, 15 to 30.' },
  variance_threshold_centavos: {
    label: 'Cash variance limit',
    hint: 'A shift that closes over or short by more than this needs a note and a supervisor approval.',
  },
  refund_window_days: {
    label: 'Refund window (days)',
    hint: 'Days after a sale that it can be refunded; 0 turns refunds off.',
  },
  bir_accredited: {
    label: 'BIR-accredited POS',
    hint: 'Only when this POS is accredited and every permit number below is filled in do receipts print as official.',
  },
  ptu_number: { label: 'Permit to Use (PTU) number' },
  accreditation_number: { label: 'Accreditation number' },
  min: { label: 'Machine identification number (MIN)' },
  serial_number: { label: 'Serial number' },
  other_deduction_label_1: { label: 'Other deduction 1 name', hint: 'Shown on pay entries and payslips.' },
  other_deduction_label_2: { label: 'Other deduction 2 name', hint: 'Shown on pay entries and payslips.' },
  other_deduction_label_3: { label: 'Other deduction 3 name', hint: 'Shown on pay entries and payslips.' },
  other_deduction_label_4: { label: 'Other deduction 4 name', hint: 'Shown on pay entries and payslips.' },
  weekend_pay_date: {
    label: 'Pay date on a weekend',
    hint: 'Applies when pay periods are generated. Holidays are not considered.',
  },
};

/** Display text for enum values that are codes. */
/** @type {Record<string, string>} */
const ENUM_TEXT = {
  symbol: 'Symbol (₱1,234.50)',
  code: 'Code (PHP 1,234.50)',
  'YYYY-MM-DD': 'YYYY-MM-DD (2026-11-30)',
  'MM/DD/YYYY': 'MM/DD/YYYY (11/30/2026)',
  'DD/MM/YYYY': 'DD/MM/YYYY (30/11/2026)',
  'MMM D, YYYY': 'MMM D, YYYY (Nov 30, 2026)',
  previous_business_day: 'Move to the Friday before',
  keep: 'Keep the date',
};

const TEXTAREA_OVER = 200;

/** Strings that stay one line whatever their limit, with the input type and autofill hint to use. */
/** @type {Record<string, { type: string, autocomplete: string }>} */
const SINGLE_LINE = {
  contact_email: { type: 'email', autocomplete: 'email' },
  contact_phone: { type: 'tel', autocomplete: 'tel' },
};

/** @param {SchemaKey} def */
const isLong = (def) => def.type === 'string' && !SINGLE_LINE[def.key] && (def.max ?? 0) > TEXTAREA_OVER;

/** @param {string} key */
function labelOf(key) {
  if (LABELS[key]) return LABELS[key].label;
  const words = key.replaceAll('_', ' ');
  return words.charAt(0).toUpperCase() + words.slice(1);
}

/** An int setting that holds an amount in centavos. @param {SchemaKey} def */
const isMoney = (def) => def.type === 'int' && def.key.endsWith('_centavos');

/** @param {SchemaKey} def */
function hintOf(def) {
  const parts = [];
  const base = LABELS[def.key]?.hint;
  if (base) parts.push(base);
  if (isMoney(def) && typeof def.min === 'number' && typeof def.max === 'number') {
    parts.push(`From ${formatCentavos(def.min)} to ${formatCentavos(def.max)}.`);
  } else if (
    def.type === 'int' &&
    def.min !== null &&
    def.min !== undefined &&
    def.max !== null &&
    def.max !== undefined
  ) {
    parts.push(`From ${def.min} to ${def.max}.`);
  }
  return parts.join(' ');
}

/** @param {SchemaKey} def */
const editable = (def) => !def.read_only;

/**
 * @param {SchemaKey} def
 * @param {RoleInfo[]} roles
 */
function roleChoices(def, roles) {
  const allowed = (def.allowed ?? []).map(String);
  const list = roles.length > 0 ? roles : allowed.map((code) => ({ code, name: code, requires_mfa: false }));
  const hintId = `setting-${def.key}-hint`;
  return html`<fieldset class="field choice-group" data-key="${def.key}">
    <legend class="field__label">${labelOf(def.key)}</legend>
    <p class="field__hint" id="${hintId}">
      Roles marked "Always required" must use two-step verification. You can add the others.
    </p>
    <div class="choice-list">
      ${list.map((role) => {
        const optional = allowed.includes(role.code);
        const locked = !optional && Boolean(role.requires_mfa);
        const fragment = html`<label class="check">
          <input type="checkbox" value="${role.code}" aria-describedby="${hintId}" />
          <span>${role.name || role.code}</span>
          ${locked ? html`<span class="tag tag--gray">Always required</span>` : null}
        </label>`;
        const box = /** @type {HTMLInputElement} */ (fragment.querySelector('input'));
        if (optional) box.name = def.key;
        else {
          box.disabled = true;
          box.checked = locked;
          box.defaultChecked = locked;
        }
        return fragment;
      })}
    </div>
    <span class="field__error" hidden
      ><svg class="i i--sm" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg
      ><span class="field__error-text"></span
    ></span>
  </fieldset>`;
}

/**
 * @param {SchemaKey} def
 * @param {RoleInfo[]} roles
 * @returns {DocumentFragment}
 */
function fieldFor(def, roles) {
  const label = labelOf(def.key);
  const hint = hintOf(def);
  const required = def.type === 'string' && (def.min ?? 0) > 0;
  switch (def.type) {
    case 'int': {
      if (isMoney(def)) {
        const money = html`<app-form-field label="${label}" hint="${hint}">
          <app-money-input name="${def.key}"></app-money-input>
        </app-form-field>`;
        const control = /** @type {HTMLElement} */ (money.querySelector('app-money-input'));
        if (typeof def.min === 'number') control.setAttribute('min', String(def.min));
        if (typeof def.max === 'number') control.setAttribute('max', String(def.max));
        return money;
      }
      const fragment = html`<app-form-field label="${label}" hint="${hint}">
        <input class="input" type="number" inputmode="numeric" step="1" name="${def.key}" />
      </app-form-field>`;
      const input = /** @type {HTMLInputElement} */ (fragment.querySelector('input'));
      if (def.min !== null && def.min !== undefined) input.min = String(def.min);
      if (def.max !== null && def.max !== undefined) input.max = String(def.max);
      return fragment;
    }
    case 'bool':
      return html`<div class="field">
        <label class="check"><input type="checkbox" name="${def.key}" /><span>${label}</span></label>
        ${hint ? html`<span class="field__hint">${hint}</span>` : null}
      </div>`;
    case 'enum':
      return html`<app-form-field label="${label}" hint="${hint}">
        <select class="select" name="${def.key}">
          ${(def.allowed ?? []).map((v) => html`<option value="${String(v)}">${ENUM_TEXT[String(v)] ?? String(v)}</option>`)}
        </select>
      </app-form-field>`;
    case 'json':
      return roleChoices(def, roles);
    default: {
      const single = SINGLE_LINE[def.key];
      const fragment = isLong(def)
        ? html`<app-form-field label="${label}" hint="${hint}">
            <textarea class="textarea" name="${def.key}" rows="3"></textarea>
          </app-form-field>`
        : html`<app-form-field label="${label}" hint="${hint}">
            <input
              class="input"
              type="${single?.type ?? 'text'}"
              name="${def.key}"
              autocomplete="${single?.autocomplete ?? 'off'}"
            />
          </app-form-field>`;
      const control = /** @type {HTMLInputElement | HTMLTextAreaElement} */ (fragment.querySelector('input, textarea'));
      if (def.max) control.maxLength = def.max;
      if (required) /** @type {HTMLElement} */ (fragment.firstElementChild).setAttribute('required', '');
      return fragment;
    }
  }
}

/**
 * The fields for a group's keys, in schema order.
 * @param {SchemaKey[]} keys
 * @param {{ roles?: RoleInfo[] }} [options]
 * @returns {DocumentFragment}
 */
export function buildSchemaFields(keys, { roles = [] } = {}) {
  return html`${keys.filter(editable).map((def) => {
    const wide = def.type === 'json' || isLong(def);
    return html`<div class="${wide ? 'span-2' : ''}">${fieldFor(def, roles)}</div>`;
  })}`;
}

/** @param {HTMLElement} root @param {string} name */
function moneyControl(root, name) {
  return /** @type {{ value: number | null } | null} */ (
    Array.from(root.querySelectorAll('app-money-input')).find((el) => el.getAttribute('name') === name) ?? null
  );
}

/**
 * @param {HTMLElement} root
 * @param {string} name
 */
function controls(root, name) {
  return /** @type {HTMLInputElement[]} */ (
    Array.from(root.querySelectorAll('input, select, textarea')).filter((el) => el.getAttribute('name') === name)
  );
}

/**
 * Puts `values` into the fields.
 * @param {HTMLElement} root
 * @param {SchemaKey[]} keys
 * @param {Record<string, unknown>} values
 */
export function fillSchemaFields(root, keys, values) {
  for (const def of keys.filter(editable)) {
    const value = values[def.key] ?? def.default;
    const money = isMoney(def) ? moneyControl(root, def.key) : null;
    if (money) {
      money.value = typeof value === 'number' && Number.isSafeInteger(value) ? value : null;
      continue;
    }
    const els = controls(root, def.key);
    if (def.type === 'json') {
      const chosen = new Set(Array.isArray(value) ? value.map(String) : []);
      for (const box of els) box.checked = chosen.has(box.value);
    } else if (def.type === 'bool') {
      if (els[0]) els[0].checked = Boolean(value);
    } else if (els[0]) {
      els[0].value = value === null || value === undefined ? '' : String(value);
    }
  }
}

/**
 * Reads the fields as typed values. An int that is not a whole number stays text so the server
 * reports it against the field.
 * @param {HTMLElement} root
 * @param {SchemaKey[]} keys
 * @returns {Record<string, unknown>}
 */
export function readSchemaFields(root, keys) {
  /** @type {Record<string, unknown>} */
  const out = {};
  for (const def of keys.filter(editable)) {
    const money = isMoney(def) ? moneyControl(root, def.key) : null;
    if (money) {
      out[def.key] = money.value ?? '';
      continue;
    }
    const els = controls(root, def.key);
    if (def.type === 'json') out[def.key] = els.filter((b) => b.checked).map((b) => b.value);
    else if (def.type === 'bool') out[def.key] = Boolean(els[0]?.checked);
    else if (def.type === 'int') {
      const text = (els[0]?.value ?? '').trim();
      out[def.key] = /^-?\d+$/.test(text) ? Number(text) : text;
    } else out[def.key] = els[0]?.value ?? '';
  }
  return out;
}

/** @param {unknown} value */
function canonical(value) {
  return JSON.stringify(Array.isArray(value) ? [...value].map(String).sort() : value);
}

/**
 * The keys whose value differs from `baseline`.
 * @param {Record<string, unknown>} current
 * @param {Record<string, unknown>} baseline
 * @param {SchemaKey[]} keys
 */
export function changedValues(current, baseline, keys) {
  /** @type {Record<string, unknown>} */
  const out = {};
  for (const def of keys.filter(editable)) {
    if (!(def.key in current)) continue;
    const before = baseline[def.key] ?? def.default;
    if (canonical(current[def.key]) !== canonical(before ?? (def.type === 'json' ? [] : ''))) {
      out[def.key] = current[def.key];
    }
  }
  return out;
}
