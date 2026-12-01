// @ts-check
/** Test helpers for the People pages: a session whose `can` understands `a|b`, and sample records. */
export {
  fakeBackend,
  flush,
  problem,
  typeInto,
  setChecked,
  submit,
  byLabel,
  buttonNamed,
} from '../account/test-support.js';

/** @param {string[]} permissions */
export function peopleSession(permissions) {
  return {
    can: (/** @type {string} */ code) => code.split('|').some((c) => permissions.includes(c)),
    me: () => ({ regional: { timezone: 'Asia/Manila', currency: 'PHP', date_format: 'Y-m-d' } }),
  };
}

const SENSITIVE = [
  'birthdate',
  'civil_status',
  'dependents',
  'mobile',
  'personal_email',
  'street',
  'barangay',
  'sss',
  'tin',
  'philhealth',
  'pagibig',
  'bank_account',
  'emergency_name',
  'emergency_relationship',
  'emergency_phone',
  'education_attainment',
  'education_school',
  'education_year',
];

/** @param {Record<string, any>} [overrides] */
export function sampleListItem(overrides = {}) {
  return {
    id: '01KB0EMP000000000000000001',
    employee_no: 'EMP-2026-0001',
    display_name: 'Dela Cruz, Maria S.',
    department: { id: '01KB0DEP000000000000000001', code: 'OPS', name: 'Operations' },
    position: { id: '01KB0POS000000000000000001', code: 'CLERK', title: 'Clerk' },
    employment_status: 'regular',
    status: 'active',
    date_hired: '2026-01-05',
    has_photo: false,
    has_account: false,
    ...overrides,
  };
}

/** @param {Record<string, any>} [overrides] */
export function sampleEmployee(overrides = {}) {
  /** @type {Record<string, { set: boolean, hint: string | null }>} */
  const sensitive = {};
  for (const f of SENSITIVE) sensitive[f] = { set: true, hint: null };
  sensitive.tin = { set: true, hint: '•••• 6789' };
  sensitive.sss = { set: true, hint: '•••• 9012' };
  sensitive.education_school = { set: false, hint: null };
  return {
    ...sampleListItem(),
    first_name: 'Maria',
    middle_name: 'Santos',
    surname: 'Dela Cruz',
    suffix: null,
    sex: 'female',
    city: 'Quezon City',
    province: 'Metro Manila',
    zip_code: '1100',
    date_separated: null,
    separation_reason: null,
    pay: {
      basic_rate_centavos: 12500,
      honorarium_rate_centavos: 0,
      other_rate_centavos: 0,
      default_basic_hours_x100: 8800,
      payroll_group: 'SEMI_MONTHLY',
      bank_name: 'Example Bank',
    },
    photo_consent_at: null,
    linked_account: null,
    sensitive,
    revealable: ['sss', 'tin', 'philhealth', 'pagibig', 'bank_account'],
    ...overrides,
  };
}
