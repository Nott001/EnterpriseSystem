// @ts-check
/**
 * Labels and small renderers shared by the People pages (spec 07).
 */
import { html } from '../../core/html.js';
import { tag } from '../account/shared.js';

export { errorText, formAlert, showAlert, isFieldError } from '../account/shared.js';

/** @type {Record<string, string>} */
export const EMPLOYMENT_STATUS = {
  regular: 'Regular',
  probationary: 'Probationary',
  contractual: 'Contractual',
  part_time: 'Part-time',
  project: 'Project-based',
};

/** Payroll groups (ADR 028 item 6, ADR 034 item 3). @type {Record<string, string>} */
export const PAYROLL_GROUP = { SEMI_MONTHLY: 'Semi-monthly', MONTHLY: 'Monthly' };

/** @type {Record<string, string>} */
export const CIVIL_STATUS = { single: 'Single', married: 'Married', widowed: 'Widowed', separated: 'Separated' };

/** @type {Record<string, string>} */
export const SEX = { female: 'Female', male: 'Male' };

/** Labels of the sensitive fields, in the order the profile shows them (ADR 028 item 2). */
/** @type {Record<string, string>} */
export const SENSITIVE_LABELS = {
  birthdate: 'Birthdate',
  civil_status: 'Civil status',
  dependents: 'Dependents',
  mobile: 'Mobile',
  personal_email: 'Personal email',
  street: 'Street',
  barangay: 'Barangay',
  sss: 'SSS number',
  tin: 'TIN',
  philhealth: 'PhilHealth number',
  pagibig: 'Pag-IBIG MID',
  bank_account: 'Bank account',
  emergency_name: 'Emergency contact',
  emergency_relationship: 'Relationship',
  emergency_phone: 'Emergency phone',
  education_attainment: 'Highest attainment',
  education_school: 'School',
  education_year: 'Year graduated',
};

/** @param {string} status `active` or `separated` */
export function employeeStatusTag(status) {
  return status === 'active' ? tag('Active', 'green') : tag('Separated', 'gray');
}

/** @param {string} value */
export function employmentLabel(value) {
  return EMPLOYMENT_STATUS[value] ?? value;
}

/** Hours × 100 as "88.00 h". @param {number} x100 */
export function formatHours(x100) {
  return `${(x100 / 100).toFixed(2)} h`;
}

/**
 * The masked text for a sensitive field: the hint (`•••• 6789`), "Hidden", or "Not set".
 * @param {{ set: boolean, hint: string | null } | undefined} masked
 */
export function maskedText(masked) {
  if (!masked || !masked.set) return 'Not set';
  return masked.hint ?? 'Hidden';
}

/** A small account icon for list rows. @param {boolean} hasAccount */
export function accountIcon(hasAccount) {
  return hasAccount
    ? html`<span class="tag tag--blue"
        ><svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-user"></use></svg
        ><span>Account</span></span
      >`
    : html`<span class="text-muted">None</span>`;
}
