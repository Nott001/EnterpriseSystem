// @ts-check
/**
 * Spec 10 payroll, in every project (synthetic data only). Each project builds its own world with the Super Admin's
 * session: a semi-monthly employee hired on the 1st of the project's own month in 2024, two Accounting users (the
 * "officer" and the "approver", ADR 042) and an Employee account linked to that employee, each onboarded once.
 *
 * The nine projects share one database and a period takes one run, so each project uses its own month: cut-off 1
 * for the UI workflow and cut-off 2 for the API checks. Employees other specs add are hired in 2026, outside
 * every 2024 period. A run also holds the employees of projects that ran before this one (they stay employed), so
 * every check looks at this project's employee only.
 *
 * - Acceptance (workflow): the officer creates a run, computes it, edits hours (the run goes back to Draft),
 *   computes again and submits; the approver approves and releases; the employee sees the payslip.
 * - Acceptance (SoD): whoever submitted can't approve their own run (403 PAYRUN_SOD_VIOLATION); another Accounting
 *   user can.
 * - Acceptance (locking): a released run refuses entry changes and compute (409 PAYRUN_INVALID_STATE).
 * - Every new page passes the baseline (axe, 44 px targets, no sideways scroll).
 */
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import {
  AUTH_DIR,
  ROOT_STATE,
  acknowledgePrivacyNotice,
  changeForcedPassword,
  enrollMfa,
  expectPageBaseline,
  open,
  readRoot,
  reauthIfAsked,
  signIn,
} from './helpers.js';

test.describe.configure({ mode: 'serial' });

const PASSWORD = 'copper lantern quiet meadow nine';
const ORIGIN = process.env.E2E_BASE_URL ?? 'https://localhost';
// Any year from 2019 (the oldest seeded rule set) to 2025 works; E2E_PAYROLL_YEAR lets a local rerun use fresh periods.
const YEAR = Number(process.env.E2E_PAYROLL_YEAR ?? 2024);

/** Project order in playwright.config.js: each project takes its own month of YEAR. */
const PROJECTS = [
  'chromium-320',
  'chromium-390',
  'chromium-768',
  'chromium-1024',
  'chromium-1366',
  'chromium-1920',
  'webkit-390',
  'webkit-1024',
  'firefox-1920',
];

/**
 * @typedef {{ username: string, state: string }} PayUser
 * @typedef {{ tag: string, month: string, employee: { id: string, name: string, no: string },
 *   officer: PayUser, approver: PayUser, staff: PayUser, runId: string }} World
 */
/** @type {World} */
let world;

/** A value unique to this project and run. @param {import('@playwright/test').TestInfo} testInfo */
const runTag = (testInfo) =>
  `${testInfo.project.name
    .replace(/[^a-z0-9]/gi, '')
    .toUpperCase()
    .slice(-6)}${Date.now().toString(36).slice(-5).toUpperCase()}`;

/**
 * A request as a signed-in API context (session cookie, XSRF and Origin, as the SPA sends them).
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {'get' | 'post' | 'patch'} method
 * @param {string} path
 * @param {{ data?: unknown, ifMatch?: string }} [options]
 */
async function send(request, method, path, { data, ifMatch } = {}) {
  const state = await request.storageState();
  const xsrf = state.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  /** @type {Record<string, string>} */
  const headers = {
    Accept: 'application/json',
    Origin: ORIGIN,
    Referer: `${ORIGIN}/`,
    'X-XSRF-TOKEN': decodeURIComponent(xsrf),
  };
  if (method !== 'get') headers['Idempotency-Key'] = randomUUID();
  if (ifMatch) headers['If-Match'] = ifMatch;
  const response = await request[method](`/api/v1${path}`, { headers, data });
  const text = await response.text();
  return { status: response.status(), body: text ? JSON.parse(text) : null, headers: response.headers(), text };
}

/**
 * JSON from a call that must answer `status` (any 2xx when not given). Re-authenticates once when asked: the
 * reauth endpoint is rate limited, and one re-auth covers the following calls for a while.
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {'get' | 'post' | 'patch'} method
 * @param {string} path
 * @param {{ data?: unknown, ifMatch?: string, status?: number, password?: string }} [options]
 */
async function call(request, method, path, { status, password, ...rest } = {}) {
  let response = await send(request, method, path, rest);
  if (response.status === 401 && response.body?.code === 'REAUTH_REQUIRED' && password) {
    const reauth = await send(request, 'post', '/auth/reauth', { data: { password } });
    expect(reauth.status, reauth.text).toBe(200);
    response = await send(request, method, path, rest);
  }
  const label = `${method.toUpperCase()} ${path}: ${response.text}`;
  if (status === undefined) expect(response.status, label).toBeLessThan(300);
  else expect(response.status, label).toBe(status);
  return response;
}

/**
 * First sign-in: forced change, MFA only when the role requires it, privacy notice. Saves the signed-in state.
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {string} username
 * @param {string} oneTime
 * @returns {Promise<PayUser>}
 */
async function onboard(browser, testInfo, username, oneTime) {
  const context = await browser.newContext({ ...testInfo.project.use });
  const page = await context.newPage();
  await signIn(page, username, oneTime);
  await changeForcedPassword(page, oneTime, PASSWORD);
  const notice = page.getByRole('dialog', { name: 'Privacy notice' });
  await expect(notice.or(page.locator('.mfa-key__value'))).toBeVisible({ timeout: 20_000 });
  if (/\/login\/enroll-mfa/.test(page.url())) await enrollMfa(page);
  await acknowledgePrivacyNotice(page);
  const state = join(AUTH_DIR, `${username}.json`);
  await context.storageState({ path: state });
  await context.close();
  return { username, state };
}

/**
 * A page signed in as `user`.
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {PayUser} user
 */
async function pageAs(browser, testInfo, user) {
  const context = await browser.newContext({ ...testInfo.project.use, storageState: user.state });
  return { context, page: await context.newPage() };
}

/**
 * An API context signed in as `user`.
 * @param {import('@playwright/test').Playwright} playwright
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {string} state
 */
const apiAs = (playwright, testInfo, state) =>
  playwright.request.newContext({
    baseURL: testInfo.project.use.baseURL,
    ignoreHTTPSErrors: true,
    storageState: state,
  });

/**
 * The run page's status tag.
 * @param {import('@playwright/test').Page} page
 */
const runStatus = (page) => page.locator('main#main [data-summary] .tag-row');

/**
 * Presses a run action and waits for the status it leads to; confirms with the password when the step-up
 * dialog appears.
 * @param {import('@playwright/test').Page} page
 * @param {string} action
 * @param {string} status
 */
async function runAction(page, action, status) {
  await page.getByRole('group', { name: 'Pay run actions' }).getByRole('button', { name: action }).click();
  if (action === 'Release payslips') {
    const confirm = page.getByRole('dialog', { name: 'Release the payslips?' });
    await confirm.getByRole('button', { name: 'Release' }).click();
  }
  await reauthIfAsked(page, PASSWORD, runStatus(page).getByText(status, { exact: true }));
}

/**
 * Opens this project's employee's entry: "Open" in the grid from 768 px, "Edit" on the phone cards.
 * @param {import('@playwright/test').Page} page
 */
async function openEntry(page) {
  const main = page.locator('main#main');
  await main.getByRole('searchbox', { name: /^Search employees/ }).fill(world.employee.no);
  await expect(main.locator('[data-count]')).toHaveText('1 entry match.');
  await main
    .getByRole('button', { name: new RegExp(`^(Open|Edit|View) ${world.employee.name}$`) })
    .and(page.locator(':visible'))
    .click();
  const drawer = page.getByRole('dialog', { name: `${world.employee.name} (${world.employee.no})` });
  await expect(drawer).toBeVisible();
  return drawer;
}

test.beforeAll(async ({ browser, playwright }, testInfo) => {
  test.setTimeout(300_000);
  const tag = runTag(testInfo);
  const index = PROJECTS.indexOf(testInfo.project.name);
  expect(index, `add ${testInfo.project.name} to PROJECTS`).toBeGreaterThanOrEqual(0);
  const month = String(index + 1).padStart(2, '0');
  const root = await apiAs(playwright, testInfo, ROOT_STATE);
  const rootPassword = readRoot().password;

  await call(root, 'post', '/payroll/periods', { data: { year: YEAR, payroll_group: 'SEMI_MONTHLY' } });
  const department = (
    await call(root, 'post', '/departments', { data: { code: `PY${tag}`.slice(0, 16), name: `Payroll ${tag}` } })
  ).body.data;
  const position = (
    await call(root, 'post', '/positions', {
      data: { code: `PY${tag}`.slice(0, 16), title: 'Payroll clerk', department_id: department.id },
    })
  ).body.data;
  const surname = `Santos ${tag.toLowerCase().replace(/[^a-z]/g, '')}`.trim();
  const employee = (
    await call(root, 'post', '/employees', {
      data: {
        first_name: 'Lea',
        surname,
        sex: 'female',
        birthdate: '1992-05-20',
        civil_status: 'single',
        department_id: department.id,
        position_id: position.id,
        employment_status: 'regular',
        date_hired: `${YEAR}-${month}-01`,
        payroll_group: 'SEMI_MONTHLY',
        basic_rate_centavos: 12_500,
        default_basic_hours_x100: 8_800,
      },
      status: 201,
    })
  ).body.data;

  /** @param {string} prefix @param {string[]} roles @param {Record<string, string>} [extra] */
  const user = async (prefix, roles, extra = {}) => {
    const username = `e2e.${prefix}.${tag.toLowerCase()}`.slice(0, 32);
    const created = await call(root, 'post', '/users', {
      data: {
        username,
        display_name: `E2E ${prefix} ${tag}`,
        roles,
        initial_password: 'generated',
        reason: 'Spec 10 end-to-end test account (synthetic).',
        ...extra,
      },
      status: 201,
      password: rootPassword,
    });
    return onboard(browser, testInfo, username, String(created.body.meta.one_time_password));
  };
  const officer = await user('pyo', ['ACCOUNTING']);
  const approver = await user('pya', ['ACCOUNTING']);
  const staff = await user('pye', ['EMPLOYEE'], {
    employee_id: employee.id,
    reason: 'Payslip access for the linked employee (synthetic).',
  });
  await root.dispose();

  world = {
    tag,
    month,
    employee: { id: employee.id, name: employee.display_name, no: employee.employee_no },
    officer,
    approver,
    staff,
    runId: '',
  };
});

test('the officer prepares a run, the approver releases it and the employee sees the payslip', async ({
  browser,
}, testInfo) => {
  test.setTimeout(240_000);
  const code = `${YEAR}-${world.month}-A`;

  // 1. The officer creates the run for this project's period.
  const officer = await pageAs(browser, testInfo, world.officer);
  let page = officer.page;
  let main = page.locator('main#main');
  await open(page, '/payroll');
  await expect(main.locator('h1')).toHaveText('Pay runs');
  await expectPageBaseline(page);
  await main.getByRole('button', { name: 'New run' }).click();
  const dialog = page.getByRole('dialog', { name: 'New pay run' });
  await dialog.getByRole('combobox', { name: /^Payroll group/ }).selectOption('SEMI_MONTHLY');
  const year = dialog.getByRole('textbox', { name: /^Year/ });
  await year.fill(String(YEAR));
  await year.press('Tab');
  const period = dialog.getByRole('combobox', { name: /^Period/ });
  await expect(period.locator('option', { hasText: code })).toHaveCount(1);
  await period.selectOption({ label: (await period.locator('option', { hasText: code }).textContent()) ?? '' });
  await expectPageBaseline(page);
  await dialog.getByRole('button', { name: 'Create run' }).click();
  await expect(page).toHaveURL(/\/payroll\/runs\/[0-9A-Z]{26}$/);
  world.runId = page.url().split('/').pop() ?? '';
  await expect(main.locator('h1')).toHaveText(`Pay run ${code}`);
  await expect(runStatus(page)).toContainText('Draft');
  await expectPageBaseline(page);

  // 2. Compute, then an edit sends the run back to Draft; compute again and submit.
  await runAction(page, 'Compute all', 'Computed');
  let drawer = await openEntry(page);
  await expect(drawer.getByRole('textbox', { name: 'Basic hours' })).toHaveValue('88');
  await expectPageBaseline(page);
  await drawer.getByRole('textbox', { name: 'Basic hours' }).fill('80');
  // The live preview recomputes without saving: 80 h at ₱125.
  await expect(drawer.locator('[data-breakdown]')).toContainText('10,000.00');
  await drawer.getByRole('button', { name: 'Save entry' }).click();
  await expect(drawer).toBeHidden();
  await expect(runStatus(page)).toContainText('Draft');
  await runAction(page, 'Compute all', 'Computed');
  await runAction(page, 'Submit for approval', 'Submitted');
  await expect(page.getByRole('group', { name: 'Pay run actions' })).toBeHidden();
  drawer = await openEntry(page);
  await expect(drawer).toContainText("This entry can't be changed now.");
  await page.keyboard.press('Escape');
  await expect(drawer).toBeHidden();
  await officer.context.close();

  // 3. The approver approves and releases.
  const approver = await pageAs(browser, testInfo, world.approver);
  page = approver.page;
  main = page.locator('main#main');
  await open(page, `/payroll/runs/${world.runId}`);
  await expect(runStatus(page)).toContainText('Submitted');
  await expectPageBaseline(page);
  await runAction(page, 'Approve', 'Approved');
  await runAction(page, 'Release payslips', 'Released');
  await expect(main).toContainText(`Approved by`);
  await main.getByRole('link', { name: 'Print payslips' }).click();
  await expect(main.locator('h1')).toHaveText(`Payslips for ${code}`);
  await expect(main).toContainText(world.employee.no);
  await expectPageBaseline(page);
  await approver.context.close();

  // 4. The employee sees the payslip.
  const staff = await pageAs(browser, testInfo, world.staff);
  page = staff.page;
  main = page.locator('main#main');
  await open(page, '/me/payslips');
  await expect(main.locator('h1')).toHaveText('My payslips');
  await expectPageBaseline(page);
  await main.getByRole('link', { name: code }).and(page.locator(':visible')).click();
  await expect(page).toHaveURL(/\/payroll\/payslips\/[0-9A-Z]{26}$/);
  await expect(main.locator('h1')).toContainText('Payslip');
  await expect(main).toContainText(`${world.employee.name} (${world.employee.no})`);
  await expect(main).toContainText('10,000.00');
  await expectPageBaseline(page);
  await staff.context.close();
});

test('roles and separation of duties hold, and a released run is locked', async ({ playwright }, testInfo) => {
  test.setTimeout(120_000);
  expect(world.runId, 'the workflow test released a run').not.toBe('');
  const officer = await apiAs(playwright, testInfo, world.officer.state);
  const root = await apiAs(playwright, testInfo, ROOT_STATE);
  const rootPassword = readRoot().password;

  // A released run refuses entry changes and compute.
  const released = (await call(officer, 'get', `/payroll/runs/${world.runId}?q=${world.employee.no}`)).body.data;
  const entry = released.entries.data[0];
  expect(entry.employee.employee_no).toBe(world.employee.no);
  const patch = await send(officer, 'patch', `/payroll/runs/${world.runId}/entries/${entry.id}`, {
    data: { basic_hours_x100: 100 },
    ifMatch: entry.etag,
  });
  expect(patch.status, patch.text).toBe(409);
  expect(patch.body.code).toBe('PAYRUN_INVALID_STATE');
  const compute = await send(officer, 'post', `/payroll/runs/${world.runId}/compute`, { data: {} });
  expect(compute.status, compute.text).toBe(409);
  expect(compute.body.code).toBe('PAYRUN_INVALID_STATE');

  // Cut-off 2 of the same month: the Super Admin prepares and submits it (it holds both permissions).
  const periods = (await call(root, 'get', `/payroll/periods?filter[payroll_group]=SEMI_MONTHLY&filter[year]=${YEAR}`))
    .body.data;
  const second = periods.find((/** @type {any} */ p) => p.code === `${YEAR}-${world.month}-B`);
  const run = (await call(root, 'post', '/payroll/runs', { data: { period_id: second.id }, status: 201 })).body.data;
  await call(root, 'post', `/payroll/runs/${run.id}/compute`, { data: {} });
  await call(root, 'post', `/payroll/runs/${run.id}/submit`, { data: {} });

  // The Super Admin may approve runs, but not one they submitted.
  const own = await call(root, 'post', `/payroll/runs/${run.id}/approve`, {
    data: {},
    status: 403,
    password: rootPassword,
  });
  expect(own.body.code).toBe('PAYRUN_SOD_VIOLATION');

  // Accounting prepares and approves (ADR 042): someone who did not submit the run may approve it.
  const approved = await call(officer, 'post', `/payroll/runs/${run.id}/approve`, { data: {}, password: PASSWORD });
  expect(approved.body.data.status).toBe('approved');

  await officer.dispose();
  await root.dispose();
});

test('the rule set and loan pages pass the baseline', async ({ browser }, testInfo) => {
  test.setTimeout(120_000);
  const approver = await pageAs(browser, testInfo, world.approver);
  let page = approver.page;
  let main = page.locator('main#main');
  await open(page, '/payroll/rule-sets');
  await expect(main.locator('h1')).toHaveText('Rule sets');
  await expect(main).toContainText('PH_2025');
  await expectPageBaseline(page);
  await main
    .getByRole('link', { name: /PH_2025\b/ })
    .and(page.locator(':visible'))
    .first()
    .click();
  await expect(page).toHaveURL(/\/payroll\/rule-sets\/[0-9A-Z]{26}$/);
  await expect(main.locator('h1')).toContainText('PH_2025');
  await expectPageBaseline(page);
  await approver.context.close();

  const officer = await pageAs(browser, testInfo, world.officer);
  page = officer.page;
  main = page.locator('main#main');
  await open(page, '/payroll/loans');
  await expect(main.locator('h1')).toHaveText('Loans and savings');
  await expectPageBaseline(page);
  await officer.context.close();
});
