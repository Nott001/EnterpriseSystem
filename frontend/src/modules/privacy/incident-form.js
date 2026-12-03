// @ts-check
/**
 * Incident fields shared by the record dialog and the edit form (ADR 037 item 21). Datetimes are
 * entered in local time (`datetime-local`) and sent as UTC ISO strings.
 */
import '../../components/app-form-field.js';
import { html } from '../../core/html.js';

export const CATEGORIES = [
  ['security', 'Security'],
  ['privacy', 'Privacy'],
  ['availability', 'Availability'],
  ['other', 'Other'],
];
export const SEVERITIES = [
  ['low', 'Low'],
  ['medium', 'Medium'],
  ['high', 'High'],
  ['critical', 'Critical'],
];
export const TEXT_FIELDS = [
  ['systems_affected', 'Systems affected'],
  ['data_affected', 'Data affected', 'Describe the kind of data, not the people. No card numbers.'],
  ['containment_actions', 'Containment actions'],
];

/** @param {string | null | undefined} iso @returns {string} the value for a datetime-local input */
export function toLocalInput(iso) {
  if (!iso) return '';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (/** @type {number} */ n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** @param {string} value a datetime-local value @returns {string | null} UTC ISO */
export function fromLocalInput(value) {
  if (!value) return null;
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? null : date.toISOString();
}

/** @param {string[][]} options */
const optionsOf = (options) => options.map(([value, label]) => html`<option value="${value}">${label}</option>`);

/** The shared fields, empty; `fillIncidentFields` sets their values once they are in a form. */
export function incidentFields() {
  return html`<app-form-field label="Title" required>
      <input class="input" name="title" autocomplete="off" maxlength="200" />
    </app-form-field>
    <div class="form-grid">
      <app-form-field label="Category" required>
        <select class="select" name="category">
          ${optionsOf(CATEGORIES)}
        </select>
      </app-form-field>
      <app-form-field label="Severity" required>
        <select class="select" name="severity">
          ${optionsOf(SEVERITIES)}
        </select>
      </app-form-field>
      <app-form-field label="Discovered" hint="Local time. Starts the 72-hour NPC clock for a breach." required>
        <input class="input" type="datetime-local" name="discovered_at" />
      </app-form-field>
      <app-form-field label="Estimated people affected">
        <input class="input num" type="text" inputmode="numeric" name="est_subjects" autocomplete="off" />
      </app-form-field>
    </div>
    <label class="check">
      <input type="checkbox" name="is_personal_data_breach" />
      <span>This is a personal data breach (notify the NPC within 72 hours)</span>
    </label>
    ${TEXT_FIELDS.map(
      ([name, label, hint]) =>
        html`<app-form-field label="${label}" hint="${hint ?? ''}">
          <textarea class="textarea" name="${name}" maxlength="5000"></textarea>
        </app-form-field>`,
    )}`;
}

/**
 * @param {HTMLFormElement} form
 * @param {any} incident
 */
export function fillIncidentFields(form, incident) {
  /** @param {string} name @param {string} value */
  const set = (name, value) => {
    const element = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name));
    if (element) element.value = value;
  };
  set('title', String(incident.title ?? ''));
  set('category', String(incident.category ?? 'security'));
  set('severity', String(incident.severity ?? 'medium'));
  set('discovered_at', toLocalInput(incident.discovered_at));
  set(
    'est_subjects',
    incident.est_subjects === null || incident.est_subjects === undefined ? '' : String(incident.est_subjects),
  );
  for (const [name] of TEXT_FIELDS) set(name, String(incident[name] ?? ''));
  const breach = /** @type {HTMLInputElement | null} */ (form.elements.namedItem('is_personal_data_breach'));
  if (breach) breach.checked = incident.is_personal_data_breach === true;
}

/**
 * Reads the shared fields; returns the body and the first problem, if any.
 * @param {HTMLFormElement} form
 */
export function readIncidentFields(form) {
  /** @param {string} name */
  const value = (name) => {
    const element = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name));
    return element ? element.value.trim() : '';
  };
  /** @type {Record<string, string>} */
  const problems = {};
  const title = value('title');
  if (title.length < 3) problems.title = 'Enter a title of at least 3 characters.';
  const discovered = fromLocalInput(value('discovered_at'));
  if (!discovered) problems.discovered_at = 'Enter when the incident was discovered.';
  const est = value('est_subjects');
  if (est !== '' && !/^\d+$/.test(est)) problems.est_subjects = 'Enter a whole number, or leave it empty.';
  const breach = /** @type {HTMLInputElement | null} */ (form.elements.namedItem('is_personal_data_breach'));
  /** @type {Record<string, unknown>} */
  const body = {
    title,
    category: value('category'),
    severity: value('severity'),
    discovered_at: discovered,
    est_subjects: est === '' ? null : Number(est),
    is_personal_data_breach: breach?.checked === true,
  };
  for (const [name] of TEXT_FIELDS) body[name] = value(name) || null;
  return { body, problems };
}

/**
 * Shows field errors under their fields and focuses the first one. True when there were none.
 * @param {HTMLFormElement} form
 * @param {Record<string, string | string[]>} problems
 */
export function showFieldErrors(form, problems) {
  for (const field of form.querySelectorAll('app-form-field')) field.removeAttribute('error');
  const names = Object.keys(problems);
  for (const name of names) {
    const message = problems[name];
    const element = /** @type {HTMLElement | null} */ (form.elements.namedItem(name));
    element?.closest('app-form-field')?.setAttribute('error', Array.isArray(message) ? message[0] : message);
  }
  if (names.length) /** @type {HTMLElement | null} */ (form.elements.namedItem(names[0]))?.focus();
  return names.length === 0;
}
