import { beforeEach, describe, expect, it } from 'vitest';
import { navRegistry } from '../../core/nav-registry.js';
import { createBatchPayslipsPage } from './batch-payslips-page.js';
import { PREVIEW_DELAY_MS } from './entry-drawer.js';
import { createLoansPage } from './loans-page.js';
import { createMyPayslipsPage } from './my-payslips-page.js';
import { createPayslipPage } from './payslip-page.js';
import { payrollRoutes, registerPayrollNav } from './register.js';
import { createRuleSetPage } from './rule-set-page.js';
import { createRuleSetsPage } from './rule-sets-page.js';
import { createRunPage } from './run-page.js';
import { createRunsPage, defaultPeriodIndex } from './runs-page.js';
import {
  APPROVER,
  AUDITOR,
  EMPLOYEE,
  ENTRY_ID,
  LOAN_ID,
  OFFICER,
  PAYSLIP_ID,
  RULES_ADMIN,
  RULE_SET_ID,
  RUN_ID,
  buttonNamed,
  byLabel,
  fakeBackend,
  flush,
  problem,
  sampleEntry,
  sampleEntryDetail,
  sampleLoan,
  samplePayslip,
  sampleRuleSet,
  sampleRun,
  typeInto,
} from './test-support.js';

async function render(factory, handlers, session = OFFICER, params = {}) {
  const backend = fakeBackend(handlers);
  const container = document.createElement('div');
  document.body.append(container);
  const page = factory(() => ({ api: backend.api, session, navigate: () => {} }));
  await page.render(container, params);
  await flush();
  return { container, calls: backend.calls, page };
}

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

describe('payroll wiring', () => {
  it('registers routes with fixed paths before :id paths, and nav entries in the Payroll group', () => {
    const paths = payrollRoutes.map((r) => r.path);
    expect(paths.indexOf('/payroll/runs/:id/payslips')).toBeLessThan(paths.indexOf('/payroll/runs/:id'));
    expect(payrollRoutes.find((r) => r.path === '/me/payslips').permission).toBe('self.payslips');
    registerPayrollNav();
    const groups = navRegistry.groups({ hasPermission: (c) => c.split('|').includes('payroll.prepare') });
    const payroll = groups.find((g) => g.group === 'Payroll');
    expect(payroll.items.map((i) => i.label)).toEqual(['Pay runs', 'Loans and savings']);
    const employee = navRegistry.groups({ hasPermission: (c) => c.split('|').includes('self.payslips') });
    expect(employee.find((g) => g.group === 'Payroll').items.map((i) => i.route)).toEqual(['/me/payslips']);
  });
});

describe('runs page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('lists runs with totals; New run is for payroll officers only', async () => {
    const { container } = await render(createRunsPage, {
      'GET /payroll/runs': { body: { data: [sampleRun()], meta: { page: { total: 1 } } } },
    });
    expect(container.textContent).toContain('2026-11-A');
    expect(container.textContent).toContain('₱44,000.00');
    expect(container.querySelector(`a[href="/payroll/runs/${RUN_ID}"]`)).not.toBeNull();
    expect(buttonNamed(container, 'New run')).not.toBeNull();

    const approver = await render(
      createRunsPage,
      { 'GET /payroll/runs': { body: { data: [], meta: { page: { total: 0 } } } } },
      APPROVER,
    );
    expect(buttonNamed(approver.container, 'New run')).toBeNull();
  });

  it('creates a run, asking for a reason when another rule set is chosen', async () => {
    const period = {
      id: '01KB0PD0000000000000000002',
      code: '2026-12-A',
      start_date: '2026-12-01',
      end_date: '2026-12-15',
      pay_date: '2026-12-15',
      run: null,
    };
    const { container, calls } = await render(createRunsPage, {
      'GET /payroll/runs': { body: { data: [], meta: { page: { total: 0 } } } },
      'GET /payroll/periods': {
        body: { data: [period, { ...period, id: 'X', code: '2026-11-A', run: { id: RUN_ID } }] },
      },
      'GET /payroll/rule-sets': {
        body: { data: [sampleRuleSet(), sampleRuleSet({ id: 'OTHER', code: 'LEGACY_2019' })] },
      },
      'POST /payroll/runs': {
        status: 201,
        body: { data: sampleRun({ period: { ...sampleRun().period, code: '2026-12-A' } }) },
      },
    });
    buttonNamed(container, 'New run').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    const periodSelect = dialog.querySelector('[name="period_id"]');
    expect([...periodSelect.options].map((o) => o.value)).toEqual([period.id]);
    const ruleSet = dialog.querySelector('[name="rule_set_id"]');
    ruleSet.value = 'OTHER';
    ruleSet.dispatchEvent(new Event('change', { bubbles: true }));
    buttonNamed(dialog, 'Create run').click();
    await flush();
    expect(calls.some((c) => c.method === 'POST' && c.path === '/payroll/runs')).toBe(false);
    expect(dialog.querySelector('[data-override-reason]').getAttribute('error')).toContain('reason');

    typeInto(dialog.querySelector('[name="rule_set_override_reason"]'), 'Board resolution 12');
    buttonNamed(dialog, 'Create run').click();
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/payroll/runs');
    expect(post.body).toEqual({
      period_id: period.id,
      rule_set_id: 'OTHER',
      rule_set_override_reason: 'Board resolution 12',
    });
  });

  it('explains a new run that came up empty', async () => {
    const empty = sampleRun({
      headcount: 0,
      payroll_group: 'MONTHLY',
      period: { ...sampleRun().period, code: '2026-01', end_date: '2026-01-31' },
    });
    const { container } = await render(createRunsPage, {
      'GET /payroll/runs': { body: { data: [], meta: { page: { total: 0 } } } },
      'GET /payroll/periods': {
        body: { data: [{ id: 'P1', code: '2026-01', start_date: '2026-01-01', end_date: '2026-01-31', run: null }] },
      },
      'GET /payroll/rule-sets': { body: { data: [] } },
      'POST /payroll/runs': { status: 201, body: { data: empty } },
    });
    buttonNamed(container, 'New run').click();
    await flush();
    buttonNamed(document.querySelector('app-modal'), 'Create run').click();
    await flush();
    const text = document.body.textContent ?? '';
    expect(text).toContain('Pay run for 2026-01 created with no employees.');
    expect(text).toContain('monthly employees hired on or before Jan 31, 2026');
  });

  it('keeps the chosen period when the year field fires change without a new year', async () => {
    const period = (/** @type {string} */ id, /** @type {string} */ code) => ({
      id,
      code,
      start_date: '2026-12-01',
      end_date: '2026-12-15',
      pay_date: '2026-12-15',
      run: null,
    });
    const { container, calls } = await render(createRunsPage, {
      'GET /payroll/runs': { body: { data: [], meta: { page: { total: 0 } } } },
      'GET /payroll/periods': { body: { data: [period('P1', '2026-01-A'), period('P2', '2026-01-B')] } },
      'GET /payroll/rule-sets': { body: { data: [] } },
      'POST /payroll/runs': { status: 201, body: { data: sampleRun() } },
    });
    buttonNamed(container, 'New run').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    const periodSelect = dialog.querySelector('[name="period_id"]');
    periodSelect.value = 'P2';
    // Leaving the year field fires change with the same year: no reload, and the choice stays.
    dialog.querySelector('[name="year"]').dispatchEvent(new Event('change', { bubbles: true }));
    await flush();
    expect(calls.filter((c) => c.path === '/payroll/periods')).toHaveLength(1);
    expect(periodSelect.value).toBe('P2');

    buttonNamed(dialog, 'Create run').click();
    await flush();
    expect(calls.find((c) => c.method === 'POST' && c.path === '/payroll/runs').body).toEqual({ period_id: 'P2' });
  });
});

describe('default period for a new run', () => {
  const p = (/** @type {string} */ id, /** @type {string} */ start, /** @type {string} */ end) => ({
    id,
    start_date: start,
    end_date: end,
  });
  const months = [
    p('JAN', '2026-01-01', '2026-01-31'),
    p('NOV', '2026-11-01', '2026-11-30'),
    p('DEC', '2026-12-01', '2026-12-31'),
  ];

  it('picks the open period that contains today, not the first of the year', () => {
    expect(defaultPeriodIndex(months, '2026-12-07')).toBe(2);
  });

  it('falls back to the latest open period that has started, then to the first', () => {
    expect(defaultPeriodIndex([months[0], months[1]], '2026-12-07')).toBe(1);
    expect(defaultPeriodIndex(months, '2025-06-01')).toBe(0);
    expect(defaultPeriodIndex([], '2026-12-07')).toBe(-1);
  });
});

describe('run page', () => {
  beforeEach(() => document.body.replaceChildren());

  const runHandlers = (run = sampleRun()) => ({ [`GET /payroll/runs/${RUN_ID}`]: { body: { data: run } } });

  it('shows the grid with inline hours and the run totals for an officer', async () => {
    const { container } = await render(createRunPage, runHandlers(), OFFICER, { id: RUN_ID });
    const grid = container.querySelector('[role="grid"]');
    expect(grid).not.toBeNull();
    expect(grid.querySelector('input[data-hours="basic_hours_x100"]').value).toBe('88');
    expect(grid.querySelector('tfoot').textContent).toContain('₱40,950.00');
    expect(container.querySelectorAll('[tabindex="0"][data-cell]')).toHaveLength(1);
    expect(buttonNamed(container, 'Compute all')).not.toBeNull();
    expect(buttonNamed(container, 'Submit for approval')).not.toBeNull();
    expect(buttonNamed(container, 'Approve')).toBeNull();
    expect(container.querySelector('.payroll-cards').textContent).toContain('Ana Reyes');
  });

  it('saves edited hours with If-Match and refreshes the summary', async () => {
    const saved = {
      ...sampleEntryDetail(),
      inputs: { ...sampleEntry().inputs, basic_hours_x100: 8000 },
      status: 'draft',
      etag: '"e2"',
    };
    const { container, calls } = await render(
      createRunPage,
      {
        ...runHandlers(),
        [`PATCH /payroll/runs/${RUN_ID}/entries/${ENTRY_ID}`]: { body: { data: saved } },
      },
      OFFICER,
      { id: RUN_ID },
    );
    const input = container.querySelector('input[data-hours="basic_hours_x100"]');
    input.value = '80';
    input.dispatchEvent(new Event('change', { bubbles: true }));
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch.body).toEqual({ basic_hours_x100: 8000 });
    expect(patch.headers['If-Match']).toBe('"e1"');
    expect(container.querySelector('[data-status]').textContent).toContain('Not computed');
    expect(calls.filter((c) => c.method === 'GET').length).toBe(2);
  });

  it('refuses hours that are not a number without calling the API', async () => {
    const { container, calls } = await render(createRunPage, runHandlers(), OFFICER, { id: RUN_ID });
    const input = container.querySelector('input[data-hours="basic_hours_x100"]');
    input.value = 'abc';
    input.dispatchEvent(new Event('change', { bubbles: true }));
    await flush();
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
  });

  it('moves the roving tab stop with the arrow keys', async () => {
    const run = sampleRun({
      entries: {
        data: [sampleEntry(), sampleEntry({ id: 'E2', employee: { ...sampleEntry().employee, name: 'Ben Cruz' } })],
        meta: { page: { total: 2 } },
      },
    });
    const { container } = await render(createRunPage, runHandlers(run), OFFICER, { id: RUN_ID });
    const first = container.querySelector('[data-cell="0:0"]');
    first.focus();
    first.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    expect(document.activeElement).toBe(container.querySelector('[data-cell="0:1"]'));
    document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    expect(document.activeElement).toBe(container.querySelector('[data-cell="1:1"]'));
    expect(container.querySelector('[data-cell="1:1"]').getAttribute('tabindex')).toBe('0');
    expect(container.querySelector('[data-cell="0:0"]').getAttribute('tabindex')).toBe('-1');
  });

  it('shows read-only hours and Approve/Reject to an approver; Approve sends an Idempotency-Key', async () => {
    const submitted = sampleRun({ status: 'submitted' });
    const { container, calls } = await render(
      createRunPage,
      {
        ...runHandlers(submitted),
        [`POST /payroll/runs/${RUN_ID}/approve`]: { body: { data: { ...submitted, status: 'approved' } } },
      },
      APPROVER,
      { id: RUN_ID },
    );
    expect(container.querySelector('input[data-hours]')).toBeNull();
    expect(buttonNamed(container, 'Reject')).not.toBeNull();
    buttonNamed(container, 'Approve').click();
    await flush();
    const post = calls.find((c) => c.path.endsWith('/approve'));
    expect(post.headers['Idempotency-Key']).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/);
  });

  it('shows the API refusal (segregation of duties) in the alert', async () => {
    const submitted = sampleRun({ status: 'submitted' });
    const { container } = await render(
      createRunPage,
      {
        ...runHandlers(submitted),
        [`POST /payroll/runs/${RUN_ID}/approve`]: problem(
          'PAYRUN_SOD_VIOLATION',
          'You prepared, submitted or edited this run, so someone else must approve it.',
          403,
        ),
      },
      APPROVER,
      { id: RUN_ID },
    );
    buttonNamed(container, 'Approve').click();
    await flush();
    expect(container.querySelector('[data-form-alert]').hidden).toBe(false);
    expect(container.querySelector('[data-form-alert]').textContent).toContain('someone else must approve');
  });

  it('says who a run takes when Add new employees finds nobody', async () => {
    const monthly = sampleRun({
      status: 'draft',
      payroll_group: 'MONTHLY',
      period: {
        ...sampleRun().period,
        payroll_group: 'MONTHLY',
        code: '2026-01',
        start_date: '2026-01-01',
        end_date: '2026-01-31',
      },
    });
    const { container } = await render(
      createRunPage,
      {
        ...runHandlers(monthly),
        [`POST /payroll/runs/${RUN_ID}/sync-entries`]: { body: { data: monthly, meta: { added: 0 } } },
      },
      OFFICER,
      { id: RUN_ID },
    );
    buttonNamed(container, 'Add new employees').click();
    await flush();
    const text = document.body.textContent ?? '';
    expect(text).toContain('No new employees to add.');
    expect(text).toContain('monthly employees hired on or before Jan 31, 2026');
  });

  it('asks for a reason before rejecting', async () => {
    const submitted = sampleRun({ status: 'submitted' });
    const { container, calls } = await render(
      createRunPage,
      {
        ...runHandlers(submitted),
        [`POST /payroll/runs/${RUN_ID}/reject`]: { body: { data: { ...submitted, status: 'draft' } } },
      },
      APPROVER,
      { id: RUN_ID },
    );
    buttonNamed(container, 'Reject').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    typeInto(dialog.querySelector('textarea'), 'Hours for Ana look wrong');
    buttonNamed(dialog, 'Reject').click();
    await flush();
    expect(calls.find((c) => c.path.endsWith('/reject')).body).toEqual({ reason: 'Hours for Ana look wrong' });
  });

  it('links to batch printing once released', async () => {
    const { container } = await render(createRunPage, runHandlers(sampleRun({ status: 'released' })), APPROVER, {
      id: RUN_ID,
    });
    expect(container.querySelector(`a[href="/payroll/runs/${RUN_ID}/payslips"]`).textContent).toContain(
      'Print payslips',
    );
  });

  it('searches entries by name or number', async () => {
    const { container, calls } = await render(createRunPage, runHandlers(), OFFICER, { id: RUN_ID });
    const search = container.querySelector('input[name="q"]');
    typeInto(search, 'Reyes');
    container.querySelector('[data-filters]').dispatchEvent(new Event('submit', { cancelable: true }));
    await flush();
    expect(calls.at(-1).query.get('q')).toBe('Reyes');
  });
});

describe('entry drawer', () => {
  beforeEach(() => document.body.replaceChildren());

  async function openDrawer(handlers = {}, session = OFFICER, run = sampleRun()) {
    const result = await render(
      createRunPage,
      {
        [`GET /payroll/runs/${RUN_ID}`]: { body: { data: run } },
        [`GET /payroll/runs/${RUN_ID}/entries/${ENTRY_ID}`]: { body: { data: sampleEntryDetail() } },
        ...handlers,
      },
      session,
      { id: RUN_ID },
    );
    result.container.querySelector(`button[data-open="${ENTRY_ID}"]`).click();
    await flush();
    return { ...result, drawer: document.querySelector('app-drawer') };
  }

  it('shows every input, the categories from settings and the stored breakdown', async () => {
    const { drawer } = await openDrawer();
    expect(drawer.getAttribute('heading')).toBe('Ana Reyes (E-0001)');
    expect(byLabel(drawer, 'Basic rate per hour (₱)').value).toBe('500.00');
    expect(byLabel(drawer, 'SSS loan (₱)').value).toBe('200.00');
    expect([...drawer.querySelector('[name="other_code_0"]').options].map((o) => o.textContent)).toContain('Canteen');
    expect(drawer.querySelector('[name="other_code_0"]').value).toBe('OTHER_1');
    expect(drawer.querySelector('[data-breakdown]').textContent).toContain('₱40,950.00');
  });

  it('previews live after a 300 ms pause, saving nothing', async () => {
    const preview = {
      totals: { gross_centavos: 4000000, total_deductions_centavos: 300000, net_centavos: 3700000 },
      warnings: [],
      lines: [
        {
          kind: 'earning',
          code: 'BASIC',
          label: 'Basic pay',
          quantity_x100: 8000,
          rate_centavos: 50000,
          amount_centavos: 4000000,
        },
      ],
    };
    const { drawer, calls } = await openDrawer({ 'POST /payroll/preview': { body: { data: preview } } });
    const hours = byLabel(drawer, 'Basic hours');
    hours.value = '80';
    hours.dispatchEvent(new Event('input', { bubbles: true }));
    await wait(PREVIEW_DELAY_MS + 50);
    await flush();
    const post = calls.find((c) => c.path === '/payroll/preview');
    expect(post.body.entry_id).toBe(ENTRY_ID);
    expect(post.body.inputs.basic_hours_x100).toBe(8000);
    expect(post.body.inputs.loans).toEqual([
      { code: 'SSS_LOAN', label: 'SSS loan', loan_id: LOAN_ID, amount_centavos: 20000 },
    ]);
    expect(drawer.querySelector('[data-preview-status]').textContent).toContain('₱37,000.00');
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
  });

  it('saves every input with If-Match and puts a field error on its control', async () => {
    let attempt = 0;
    const { drawer, calls } = await openDrawer({
      [`PATCH /payroll/runs/${RUN_ID}/entries/${ENTRY_ID}`]: () => {
        attempt++;
        return attempt === 1
          ? problem('VALIDATION_FAILED', 'Check the form.', 422, {
              'loans.0.reason': ['Give a reason for changing this deduction.'],
            })
          : { body: { data: { ...sampleEntryDetail(), status: 'draft' } } };
      },
    });
    typeInto(byLabel(drawer, 'SSS loan (₱)'), '100');
    buttonNamed(drawer, 'Add adjustment').click();
    typeInto(drawer.querySelector('[name="adj_label_0"]'), 'October underpayment');
    typeInto(drawer.querySelector('[name="adj_amount_0"]'), '-50');
    buttonNamed(drawer, 'Save entry').click();
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch.headers['If-Match']).toBe('"e1"');
    expect(patch.body.loans).toEqual([{ loan_id: LOAN_ID, amount_centavos: 10000 }]);
    expect(patch.body.other_deductions).toEqual([{ code: 'OTHER_1', amount_centavos: 5000, note: 'Nov' }]);
    expect(patch.body.adjustments).toEqual([
      { label: 'October underpayment', amount_centavos: -5000, note: null, reference_entry_id: null },
    ]);
    expect(drawer.querySelector('[name="loan_reason_0"]').closest('app-form-field').getAttribute('error')).toContain(
      'reason',
    );

    typeInto(drawer.querySelector('[name="loan_reason_0"]'), 'Employee asked');
    buttonNamed(drawer, 'Save entry').click();
    await flush();
    expect(calls.filter((c) => c.method === 'PATCH').at(-1).body.loans[0].reason).toBe('Employee asked');
    expect(document.querySelector('app-drawer')).toBeNull();
  });

  it('returns focus to the entry after a save redraws the grid', async () => {
    const { container } = await openDrawer({
      [`PATCH /payroll/runs/${RUN_ID}/entries/${ENTRY_ID}`]: {
        body: { data: { ...sampleEntryDetail(), status: 'draft' } },
      },
    });
    const drawer = document.querySelector('app-drawer');
    typeInto(byLabel(drawer, 'Basic hours'), '80');
    buttonNamed(drawer, 'Save entry').click();
    await flush();
    await flush();
    expect(document.querySelector('app-drawer')).toBeNull();
    expect(document.activeElement).toBe(container.querySelector(`[data-cell][data-open="${ENTRY_ID}"]`));
  });

  it('rejects a zero adjustment before sending', async () => {
    const { drawer, calls } = await openDrawer();
    buttonNamed(drawer, 'Add adjustment').click();
    typeInto(drawer.querySelector('[name="adj_label_0"]'), 'Nothing');
    typeInto(drawer.querySelector('[name="adj_amount_0"]'), '0');
    buttonNamed(drawer, 'Save entry').click();
    await flush();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
    expect(drawer.querySelector('[name="adj_amount_0"]').closest('app-form-field').getAttribute('error')).toContain(
      'other than zero',
    );
  });

  it('is read-only for an approver', async () => {
    const { drawer } = await openDrawer({}, APPROVER, sampleRun({ status: 'submitted' }));
    expect(byLabel(drawer, 'Basic hours').disabled).toBe(true);
    expect(buttonNamed(drawer, 'Save entry')).toBeNull();
  });
});

describe('payslips', () => {
  beforeEach(() => document.body.replaceChildren());

  it('shows a payslip with the confidential mark, net pay, year to date and the rule set', async () => {
    const { container } = await render(
      createPayslipPage,
      { [`GET /payroll/payslips/${PAYSLIP_ID}`]: { body: { data: samplePayslip() } } },
      EMPLOYEE,
      { id: PAYSLIP_ID },
    );
    const text = container.textContent;
    expect(text).toContain('Confidential');
    expect(text).toContain('Payslip PS-2026-11-A-E-0001');
    expect(text).toContain('₱40,950.00');
    expect(text).toContain('₱88,000.00');
    expect(text).toContain('PH_2025 v1');
    expect(text).toContain('88 h × ₱500.00');
    expect(container.querySelector('a[href="/me/payslips"]')).not.toBeNull();
    expect(buttonNamed(container, 'Print or save as PDF')).not.toBeNull();
  });

  it('says so when the payslip is not found (someone else’s)', async () => {
    const { container } = await render(createPayslipPage, {}, EMPLOYEE, { id: PAYSLIP_ID });
    expect(container.querySelector('[role="alert"]')).not.toBeNull();
  });

  it('lists my released payslips, or explains an unlinked account', async () => {
    const mine = {
      id: PAYSLIP_ID,
      payslip_no: 'PS-2026-11-A-E-0001',
      period: samplePayslip().period,
      gross_centavos: 4400000,
      total_deductions_centavos: 305000,
      net_centavos: 4095000,
    };
    const { container } = await render(
      createMyPayslipsPage,
      { 'GET /me/payslips': { body: { data: [mine], meta: { linked: true } } } },
      EMPLOYEE,
    );
    expect(container.querySelector(`a[href="/payroll/payslips/${PAYSLIP_ID}"]`)).not.toBeNull();

    const unlinked = await render(
      createMyPayslipsPage,
      { 'GET /me/payslips': { body: { data: [], meta: { linked: false } } } },
      EMPLOYEE,
    );
    expect(unlinked.container.textContent).toContain("isn't linked to an employee");
  });

  it('prints every payslip of a released run', async () => {
    const run = sampleRun({
      status: 'released',
      entries: { data: [sampleEntry({ payslip_id: PAYSLIP_ID })], meta: { page: { total: 1 } } },
    });
    const { container } = await render(
      createBatchPayslipsPage,
      {
        [`GET /payroll/runs/${RUN_ID}`]: { body: { data: run } },
        [`GET /payroll/payslips/${PAYSLIP_ID}`]: { body: { data: samplePayslip() } },
      },
      APPROVER,
      { id: RUN_ID },
    );
    expect(container.querySelectorAll('.payslip')).toHaveLength(1);
    expect(buttonNamed(container, 'Print all')).not.toBeNull();
  });
});

describe('rule sets', () => {
  beforeEach(() => document.body.replaceChildren());

  it('lists rule sets with links', async () => {
    const { container } = await render(
      createRuleSetsPage,
      { 'GET /payroll/rule-sets': { body: { data: [sampleRuleSet()] } } },
      AUDITOR,
    );
    expect(container.querySelector(`a[href="/payroll/rule-sets/${RULE_SET_ID}"]`).textContent).toBe('PH_2025 v1');
  });

  it('shows an auditor the rendered tables, with no clone, editor or sandbox', async () => {
    const { container } = await render(
      createRuleSetPage,
      { [`GET /payroll/rule-sets/${RULE_SET_ID}`]: { body: { data: sampleRuleSet() } } },
      AUDITOR,
      { id: RULE_SET_ID },
    );
    expect(container.textContent).toContain('Monthly salary credit steps');
    expect(container.textContent).toContain('₱2,202,500.00');
    expect(buttonNamed(container, 'Clone to draft')).toBeNull();
    expect(container.querySelector('[data-rule-form]')).toBeNull();
    expect(container.querySelector('[data-sandbox] form')).toBeNull();
  });

  it('clones to a draft', async () => {
    const draft = sampleRuleSet({ id: 'DRAFT', version: 2, status: 'draft', editable: true });
    const { container, calls } = await render(
      createRuleSetPage,
      {
        [`GET /payroll/rule-sets/${RULE_SET_ID}`]: { body: { data: sampleRuleSet() } },
        'POST /payroll/rule-sets': { status: 201, body: { data: draft } },
      },
      RULES_ADMIN,
      { id: RULE_SET_ID },
    );
    buttonNamed(container, 'Clone to draft').click();
    await flush();
    buttonNamed(document.querySelector('app-modal'), 'Create draft').click();
    await flush();
    expect(calls.find((c) => c.method === 'POST').body).toEqual({
      from_id: RULE_SET_ID,
      code: 'PH_2025',
      name: 'Philippines 2025 rates (semi-monthly)',
    });
  });

  it('edits a draft: flags a bad bracket as you type, then saves with If-Match', async () => {
    const draft = sampleRuleSet({ status: 'draft', editable: true, effective_from: null, activated_by: null });
    const { container, calls } = await render(
      createRuleSetPage,
      {
        [`GET /payroll/rule-sets/${RULE_SET_ID}`]: { body: { data: draft } },
        [`PATCH /payroll/rule-sets/${RULE_SET_ID}`]: (call) => ({
          body: { data: { ...draft, definition: call.body.definition, etag: '"s2"' } },
        }),
      },
      RULES_ADMIN,
      { id: RULE_SET_ID },
    );
    const base = container.querySelector('[name="tax.table.2.base"]');
    typeInto(base, '20,000.00');
    await wait(350);
    expect(base.closest('app-form-field').getAttribute('error')).toContain('₱22,500.00');

    buttonNamed(container, 'Save draft').click();
    await flush();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);

    typeInto(base, '22,500.00');
    typeInto(container.querySelector('[name="sss.ee_rate_ppm"]'), '5.5');
    buttonNamed(container, 'Save draft').click();
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch.headers['If-Match']).toBe('"s1"');
    expect(patch.body.definition.sss.ee_rate_ppm).toBe(55000);
    expect(patch.body.definition.tax.table[2].base).toBe(2250000);
  });

  it('activates a draft from an effective date', async () => {
    const draft = sampleRuleSet({ status: 'draft', editable: true });
    const { container, calls } = await render(
      createRuleSetPage,
      {
        [`GET /payroll/rule-sets/${RULE_SET_ID}`]: { body: { data: draft } },
        [`POST /payroll/rule-sets/${RULE_SET_ID}/activate`]: {
          body: { data: { ...draft, status: 'active', editable: false } },
        },
      },
      RULES_ADMIN,
      { id: RULE_SET_ID },
    );
    buttonNamed(container, 'Activate').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    typeInto(dialog.querySelector('[name="effective_from"]'), '2027-01-01');
    buttonNamed(dialog, 'Activate').click();
    await flush();
    expect(calls.find((c) => c.path.endsWith('/activate')).body).toEqual({ effective_from: '2027-01-01' });
  });

  it('runs the calculator sandbox through the preview endpoint', async () => {
    const preview = {
      totals: { gross_centavos: 4400000, total_deductions_centavos: 300000, net_centavos: 4100000 },
      warnings: ['NET_NEGATIVE'],
      lines: [],
    };
    const { container, calls } = await render(
      createRuleSetPage,
      {
        [`GET /payroll/rule-sets/${RULE_SET_ID}`]: { body: { data: sampleRuleSet() } },
        'POST /payroll/preview': { body: { data: preview } },
      },
      OFFICER,
      { id: RULE_SET_ID },
    );
    const form = container.querySelector('[data-sandbox] form');
    form.querySelector('[name="cutoff_index"]').value = '2';
    typeInto(form.querySelector('[name="prior_gross"]'), '44,000');
    buttonNamed(form, 'Calculate').click();
    await flush();
    const post = calls.find((c) => c.path === '/payroll/preview');
    expect(post.body).toMatchObject({
      rule_set_id: RULE_SET_ID,
      cutoff_index: 2,
      inputs: { basic_rate_centavos: 50000, basic_hours_x100: 8800 },
    });
    expect(post.body.prior_cutoff.gross_centavos).toBe(4400000);
    expect(container.querySelector('[data-sandbox-status]').textContent).toContain('₱41,000.00');
    expect(container.textContent).toContain('Net pay is below zero');
  });
});

describe('loans page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('lists loans and shows the ledger history in a drawer', async () => {
    const ledger = [
      {
        amount_centavos: 20000,
        balance_after_centavos: 2980000,
        posted_at: '2026-11-15T02:00:00.000Z',
        run_id: RUN_ID,
        period_code: '2026-11-A',
      },
    ];
    const { container } = await render(createLoansPage, {
      'GET /payroll/loans': { body: { data: [sampleLoan()], meta: { page: { total: 1 } } } },
      [`GET /payroll/loans/${LOAN_ID}`]: { body: { data: { ...sampleLoan(), principal_editable: false, ledger } } },
    });
    expect(container.textContent).toContain('₱29,800.00');
    container.querySelector('[data-history]').click();
    await flush();
    const drawer = container.querySelector('app-drawer');
    expect(drawer.getAttribute('heading')).toBe('SSS loan: Ana Reyes');
    expect(drawer.querySelector(`a[href="/payroll/runs/${RUN_ID}"]`).textContent).toBe('2026-11-A');
  });

  it('edits only what changed, with If-Match; the principal is fixed after a posting', async () => {
    const { container, calls } = await render(createLoansPage, {
      'GET /payroll/loans': { body: { data: [sampleLoan()], meta: { page: { total: 1 } } } },
      [`GET /payroll/loans/${LOAN_ID}`]: { body: { data: { ...sampleLoan(), principal_editable: false, ledger: [] } } },
      [`PATCH /payroll/loans/${LOAN_ID}`]: { body: { data: { ...sampleLoan(), status: 'paused' } } },
    });
    container.querySelector('[data-edit]').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    expect(dialog.querySelector('[name="principal"]')).toBeNull();
    dialog.querySelector('[name="status"]').value = 'paused';
    buttonNamed(dialog, 'Save').click();
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch.body).toEqual({ status: 'paused' });
    expect(patch.headers['If-Match']).toBe('"l1"');
  });

  it('adds a loan after finding the employee and choosing a start period', async () => {
    const { container, calls } = await render(createLoansPage, {
      'GET /payroll/loans': { body: { data: [], meta: { page: { total: 0 } } } },
      'GET /employees': {
        body: { data: [{ id: '01KB0EM0000000000000000001', employee_no: 'E-0001', display_name: 'Ana Reyes' }] },
      },
      'GET /payroll/periods': { body: { data: [{ id: '01KB0PD0000000000000000001', code: '2026-11-A' }] } },
      'POST /payroll/loans': { status: 201, body: { data: sampleLoan() } },
    });
    buttonNamed(container, 'Add loan or savings').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    typeInto(dialog.querySelector('[name="employee_q"]'), 'A');
    await wait(350);
    await flush();
    const results = /** @type {HTMLElement} */ (dialog.querySelector('[data-employee-results]'));
    expect(results.hidden).toBe(false);
    expect(results.textContent).toContain('Ana Reyes');
    /** @type {HTMLButtonElement} */ (results.querySelector('[data-employee-id]')).click();
    await flush();
    expect(dialog.querySelector('[name="employee_id"]').value).toBe('01KB0EM0000000000000000001');
    typeInto(dialog.querySelector('[name="principal"]'), '30,000');
    typeInto(dialog.querySelector('[name="amortization"]'), '200');
    buttonNamed(dialog, 'Save').click();
    await flush();
    expect(calls.find((c) => c.method === 'POST').body).toEqual({
      employee_id: '01KB0EM0000000000000000001',
      type: 'sss_loan',
      principal_centavos: 3000000,
      amortization_centavos: 20000,
      start_period_id: '01KB0PD0000000000000000001',
    });
  });
});
