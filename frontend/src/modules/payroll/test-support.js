// Test helpers for the payroll pages. Imported by *.test.js files only; never by production code.
export { buttonNamed, byLabel, fakeBackend, flush, problem, typeInto } from '../account/test-support.js';

/** @param {string[]} permissions */
export function payrollSession(permissions) {
  return { can: (/** @type {string} */ code) => code.split('|').some((c) => permissions.includes(c)) };
}

export const OFFICER = payrollSession(['payroll.prepare']);
export const APPROVER = payrollSession(['payroll.approve']);
export const RULES_ADMIN = payrollSession(['payroll.rules.manage']);
export const AUDITOR = payrollSession(['reports.payroll']);
export const EMPLOYEE = payrollSession(['self.payslips']);

export const RUN_ID = '01KB0RN0000000000000000001';
export const ENTRY_ID = '01KB0EN0000000000000000001';
export const LOAN_ID = '01KB0LN0000000000000000001';
export const RULE_SET_ID = '01KB0RS0000000000000000001';
export const PAYSLIP_ID = '01KB0PS0000000000000000001';

const person = { id: '01KB0US0000000000000000001', display_name: 'Olive Officer' };

/** @param {Record<string, any>} [overrides] */
export function sampleEntry(overrides = {}) {
  return {
    id: ENTRY_ID,
    employee: {
      id: '01KB0EM0000000000000000001',
      employee_no: 'E-0001',
      name: 'Ana Reyes',
      department: 'Faculty',
      position: 'Teacher',
    },
    inputs: {
      basic_rate_centavos: 50000,
      basic_hours_x100: 8800,
      honorarium_rate_centavos: 0,
      honorarium_hours_x100: 0,
      other_rate_centavos: 0,
      other_hours_x100: 0,
    },
    results: {
      gross_centavos: 4400000,
      sss_centavos: 100000,
      philhealth_centavos: 55000,
      pagibig_centavos: 10000,
      taxable_centavos: 4235000,
      tax_centavos: 120000,
      loans_centavos: 20000,
      other_deductions_centavos: 0,
      total_deductions_centavos: 305000,
      net_centavos: 4095000,
    },
    status: 'computed',
    warnings: [],
    edited: false,
    payslip_id: null,
    etag: '"e1"',
    ...overrides,
  };
}

/** @param {Record<string, any>} [overrides] */
export function sampleRun(overrides = {}) {
  return {
    id: RUN_ID,
    period: {
      id: '01KB0PD0000000000000000001',
      payroll_group: 'SEMI_MONTHLY',
      code: '2026-11-A',
      start_date: '2026-11-01',
      end_date: '2026-11-15',
      pay_date: '2026-11-15',
      cutoff_index: 1,
    },
    payroll_group: 'SEMI_MONTHLY',
    rule_set: { id: RULE_SET_ID, code: 'PH_2025', version: 1, name: 'Philippines 2025 rates (semi-monthly)' },
    rule_set_override_reason: null,
    status: 'computed',
    headcount: 1,
    totals: { gross_centavos: 4400000, deductions_centavos: 305000, net_centavos: 4095000 },
    created_by: person,
    created_at: '2026-11-14T01:00:00.000Z',
    submitted_by: null,
    submitted_at: null,
    approved_by: null,
    approved_at: null,
    rejected_reason: null,
    released_by: null,
    released_at: null,
    etag: '"r1"',
    entries: { data: [sampleEntry()], meta: { page: { number: 1, size: 100, total: 1 } } },
    ...overrides,
  };
}

/** @param {Record<string, any>} [overrides] */
export function sampleEntryDetail(overrides = {}) {
  return {
    ...sampleEntry(),
    other_deduction_labels: { OTHER_1: 'Canteen', OTHER_2: 'Uniform', OTHER_3: 'Other 3', OTHER_4: 'Other 4' },
    lines: [
      {
        kind: 'earning',
        code: 'BASIC',
        label: 'Basic pay',
        quantity_x100: 8800,
        rate_centavos: 50000,
        amount_centavos: 4400000,
        loan_id: null,
        reference_entry_id: null,
        note: null,
        entered: false,
      },
      {
        kind: 'contribution',
        code: 'SSS',
        label: 'SSS',
        quantity_x100: null,
        rate_centavos: null,
        amount_centavos: 100000,
        loan_id: null,
        reference_entry_id: null,
        note: null,
        entered: false,
      },
      {
        kind: 'loan',
        code: 'SSS_LOAN',
        label: 'SSS loan',
        quantity_x100: null,
        rate_centavos: null,
        amount_centavos: 20000,
        loan_id: LOAN_ID,
        reference_entry_id: null,
        note: null,
        entered: true,
      },
      {
        kind: 'other',
        code: 'OTHER_1',
        label: 'Canteen',
        quantity_x100: null,
        rate_centavos: null,
        amount_centavos: 5000,
        loan_id: null,
        reference_entry_id: null,
        note: 'Nov',
        entered: true,
      },
    ],
    ...overrides,
  };
}

export const PH_2025 = {
  periods_per_year: 24,
  contribution_basis_mode: 'monthly_projected',
  sss: { method: 'msc_step', basis: 'gross', msc_min: 500000, msc_max: 3500000, step: 50000, ee_rate_ppm: 50000 },
  philhealth: {
    method: 'premium_share',
    basis: 'basic',
    rate_ppm: 50000,
    salary_floor: 1000000,
    salary_ceiling: 10000000,
    employee_share_ppm: 500000,
  },
  pagibig: {
    method: 'tiered_cap',
    basis: 'gross',
    low_threshold: 150000,
    low_rate_ppm: 10000,
    rate_ppm: 20000,
    cap: 20000,
  },
  tax: {
    taxable_basis: 'gross_less_contributions',
    table: [
      { over: 0, up_to: 25000000, base: 0, rate_ppm: 0 },
      { over: 25000000, up_to: 40000000, base: 0, rate_ppm: 150000 },
      { over: 40000000, up_to: 80000000, base: 2250000, rate_ppm: 200000 },
      { over: 80000000, up_to: 200000000, base: 10250000, rate_ppm: 250000 },
      { over: 200000000, up_to: 800000000, base: 40250000, rate_ppm: 300000 },
      { over: 800000000, up_to: null, base: 220250000, rate_ppm: 350000 },
    ],
  },
};

/** @param {Record<string, any>} [overrides] */
export function sampleRuleSet(overrides = {}) {
  return {
    id: RULE_SET_ID,
    code: 'PH_2025',
    version: 1,
    name: 'Philippines 2025 rates (semi-monthly)',
    status: 'active',
    periods_per_year: 24,
    effective_from: '2025-01-01',
    editable: false,
    in_use: true,
    created_by: { id: '00000000000000000000000000', display_name: 'System' },
    created_at: '2026-01-01T00:00:00.000Z',
    activated_by: { id: '00000000000000000000000000', display_name: 'System' },
    activated_at: '2026-01-01T00:00:00.000Z',
    definition: structuredClone(PH_2025),
    etag: '"s1"',
    ...overrides,
  };
}

/** @param {Record<string, any>} [overrides] */
export function sampleLoan(overrides = {}) {
  return {
    id: LOAN_ID,
    employee: { id: '01KB0EM0000000000000000001', employee_no: 'E-0001', name: 'Ana Reyes' },
    type: 'sss_loan',
    type_label: 'SSS loan',
    is_savings: false,
    principal_centavos: 3000000,
    amortization_centavos: 20000,
    balance_centavos: 2980000,
    status: 'active',
    start_period: { id: '01KB0PD0000000000000000001', code: '2026-11-A' },
    created_at: '2026-11-01T00:00:00.000Z',
    etag: '"l1"',
    ...overrides,
  };
}

/** @param {Record<string, any>} [overrides] */
export function samplePayslip(overrides = {}) {
  return {
    id: PAYSLIP_ID,
    payslip_no: 'PS-2026-11-A-E-0001',
    published_at: '2026-11-15T02:00:00.000Z',
    company: {
      legal_name: 'Sample School Inc.',
      trade_name: 'Sample School',
      address: '1 Main St',
      tin: '000-000-000-000',
    },
    employee: {
      id: '01KB0EM0000000000000000001',
      employee_no: 'E-0001',
      name: 'Ana Reyes',
      department: 'Faculty',
      position: 'Teacher',
    },
    period: {
      code: '2026-11-A',
      start_date: '2026-11-01',
      end_date: '2026-11-15',
      pay_date: '2026-11-15',
      payroll_group: 'SEMI_MONTHLY',
    },
    rule_set: { code: 'PH_2025', version: 1 },
    lines: sampleEntryDetail().lines,
    totals: {
      gross_centavos: 4400000,
      sss_centavos: 100000,
      philhealth_centavos: 55000,
      pagibig_centavos: 10000,
      contributions_centavos: 165000,
      tax_centavos: 120000,
      loans_centavos: 20000,
      other_deductions_centavos: 0,
      total_deductions_centavos: 305000,
      net_centavos: 4095000,
    },
    ytd: { gross_centavos: 8800000, tax_centavos: 240000, contributions_centavos: 330000 },
    ...overrides,
  };
}
