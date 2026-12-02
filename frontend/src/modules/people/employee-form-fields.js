// @ts-check
/**
 * The registration and edit form's fields, by tab (spec 07 §4, ADR 028). Formats are hints only;
 * the API validates and its messages are shown next to the field.
 */
import { CIVIL_STATUS, EMPLOYMENT_STATUS, PAYROLL_GROUP, SEX } from './shared.js';

/**
 * @typedef {object} FieldSpec
 * @property {string} name API field
 * @property {string} label
 * @property {'text' | 'email' | 'tel' | 'date' | 'number' | 'select' | 'money' | 'hours' | 'textarea'} type
 * @property {boolean} [required]
 * @property {string} [hint]
 * @property {Record<string, string>} [options] value → label, for selects
 * @property {number} [maxlength]
 * @property {boolean} [sensitive] masked in edit; sent only after "Replace"
 * @property {string} [autocomplete]
 * @property {string} [inputmode]
 */

/** @typedef {{ label: string, fields: FieldSpec[] }} TabSpec */

/** @type {TabSpec[]} */
export const TABS = [
  {
    label: 'Personal',
    fields: [
      { name: 'first_name', label: 'First name', type: 'text', required: true, maxlength: 100 },
      { name: 'middle_name', label: 'Middle name', type: 'text', maxlength: 100 },
      { name: 'surname', label: 'Surname', type: 'text', required: true, maxlength: 100 },
      { name: 'suffix', label: 'Suffix', type: 'text', maxlength: 10, hint: 'For example Jr. or III.' },
      { name: 'sex', label: 'Sex', type: 'select', required: true, options: SEX },
      { name: 'birthdate', label: 'Birthdate', type: 'date', required: true, sensitive: true },
      {
        name: 'civil_status',
        label: 'Civil status',
        type: 'select',
        required: true,
        options: CIVIL_STATUS,
        sensitive: true,
      },
      { name: 'dependents', label: 'Dependents', type: 'number', sensitive: true, hint: '0 to 20.' },
    ],
  },
  {
    label: 'Contact & Address',
    fields: [
      {
        name: 'mobile',
        label: 'Mobile',
        type: 'tel',
        maxlength: 20,
        sensitive: true,
        hint: 'For example 0917 123 4567.',
      },
      { name: 'personal_email', label: 'Personal email', type: 'email', maxlength: 254, sensitive: true },
      { name: 'street', label: 'Street', type: 'text', maxlength: 200, sensitive: true },
      { name: 'barangay', label: 'Barangay', type: 'text', maxlength: 100, sensitive: true },
      { name: 'city', label: 'City or municipality', type: 'text', maxlength: 100 },
      { name: 'province', label: 'Province', type: 'text', maxlength: 100 },
      { name: 'zip_code', label: 'ZIP code', type: 'text', maxlength: 4, inputmode: 'numeric', hint: '4 digits.' },
    ],
  },
  {
    label: 'Government IDs',
    fields: [
      {
        name: 'sss',
        label: 'SSS number',
        type: 'text',
        maxlength: 20,
        inputmode: 'numeric',
        sensitive: true,
        hint: '##-#######-# (10 digits).',
      },
      {
        name: 'tin',
        label: 'TIN',
        type: 'text',
        maxlength: 20,
        inputmode: 'numeric',
        sensitive: true,
        hint: '###-###-### or ###-###-###-### (9 or 12 digits).',
      },
      {
        name: 'philhealth',
        label: 'PhilHealth number',
        type: 'text',
        maxlength: 20,
        inputmode: 'numeric',
        sensitive: true,
        hint: '##-#########-# (12 digits).',
      },
      {
        name: 'pagibig',
        label: 'Pag-IBIG MID',
        type: 'text',
        maxlength: 20,
        inputmode: 'numeric',
        sensitive: true,
        hint: '####-####-#### (12 digits).',
      },
    ],
  },
  {
    label: 'Employment',
    fields: [
      { name: 'department_id', label: 'Department', type: 'select', required: true, options: {} },
      { name: 'position_id', label: 'Position', type: 'select', required: true, options: {} },
      {
        name: 'employment_status',
        label: 'Employment status',
        type: 'select',
        required: true,
        options: EMPLOYMENT_STATUS,
      },
      { name: 'date_hired', label: 'Date hired', type: 'date', required: true },
    ],
  },
  {
    label: 'Pay Defaults',
    fields: [
      { name: 'basic_rate_centavos', label: 'Basic rate per hour', type: 'money', hint: '₱0 to ₱1,000,000.' },
      { name: 'honorarium_rate_centavos', label: 'Honorarium rate per hour', type: 'money', hint: '₱0 to ₱1,000,000.' },
      { name: 'other_rate_centavos', label: 'Other rate per hour', type: 'money', hint: '₱0 to ₱1,000,000.' },
      {
        name: 'default_basic_hours',
        label: 'Default basic hours per pay period',
        type: 'hours',
        hint: '0 to 999.99 hours.',
      },
      { name: 'payroll_group', label: 'Payroll group', type: 'select', required: true, options: PAYROLL_GROUP },
      { name: 'bank_name', label: 'Bank', type: 'text', maxlength: 100 },
      {
        name: 'bank_account',
        label: 'Bank account number',
        type: 'text',
        maxlength: 34,
        inputmode: 'numeric',
        sensitive: true,
      },
    ],
  },
  {
    label: 'Emergency',
    fields: [
      { name: 'emergency_name', label: 'Contact name', type: 'text', maxlength: 100, sensitive: true },
      { name: 'emergency_relationship', label: 'Relationship', type: 'text', maxlength: 50, sensitive: true },
      { name: 'emergency_phone', label: 'Contact phone', type: 'tel', maxlength: 20, sensitive: true },
    ],
  },
  { label: 'Photo & Consent', fields: [] },
  {
    label: 'Education',
    fields: [
      {
        name: 'education_attainment',
        label: 'Highest attainment',
        type: 'text',
        maxlength: 100,
        sensitive: true,
        hint: 'Optional.',
      },
      { name: 'education_school', label: 'School', type: 'text', maxlength: 150, sensitive: true, hint: 'Optional.' },
      { name: 'education_year', label: 'Year graduated', type: 'number', sensitive: true, hint: 'Optional.' },
    ],
  },
];

/** Every field spec by name. */
export const FIELDS = new Map(TABS.flatMap((t) => t.fields).map((f) => [f.name, f]));

/** The tab index holding a field (server error keys map here); -1 when none. @param {string} name */
export function tabOf(name) {
  const key = name === 'default_basic_hours_x100' ? 'default_basic_hours' : name;
  if (key === 'photo' || key === 'consent') return TABS.findIndex((t) => t.label === 'Photo & Consent');
  return TABS.findIndex((t) => t.fields.some((f) => f.name === key));
}
