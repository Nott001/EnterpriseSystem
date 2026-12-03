// @ts-check
/**
 * Spec 11 reports, exports and access reviews, in every project (synthetic data only). Each project makes its own
 * Supervisor (assigned to one of two new terminals) and Auditor through the Super Admin.
 *
 * - Scope (AC-04): the Supervisor may read their terminal's sales; asking for the other terminal is 403
 *   TERMINAL_OUT_OF_SCOPE.
 * - Exports (AC-06): a CSV needs a reason and a step-up, is queued, becomes ready and downloads; another user gets
 *   404 for it. A print export opens a watermarked print view that fits A4 landscape.
 * - Access review (AC-07): start, decide every account (another reviewer decides the reviewer's own), sign off; the
 *   page then shows the record read-only.
 * - Every report page passes the baseline (axe, 44 px targets, tables scroll in their own region, no page
 *   sideways scroll).
 */
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import {
  AUTH_DIR,
  ROOT_STATE,
  acknowledgePrivacyNotice,
  changeForcedPassword,
  createEmployee,
  enrollMfa,
  expectNoHorizontalOverflow,
  expectPageBaseline,
  open,
  readRoot,
  signIn,
} from './helpers.js';

test.describe.configure({ mode: 'serial' });

const PASSWORD = 'amber harbour slow kettle seven';
const ORIGIN = process.env.E2E_BASE_URL ?? 'https://localhost';

/** @typedef {{ id: string, username: string, state: string }} ReportUser */
/** @type {{ supervisor: ReportUser, auditor: ReportUser, mine: string, other: string }} */
let world;

/**
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {'get' | 'post' | 'patch' | 'put'} method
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
  /** @type {any} */
  let body;
  try {
    body = text ? JSON.parse(text) : null;
  } catch {
    body = null; // CSV and other non-JSON bodies
  }
  return { status: response.status(), body, headers: response.headers(), text };
}

/**
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {'get' | 'post' | 'patch' | 'put'} method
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
  const label = `${method.toUpperCase()} ${path}: ${response.text.slice(0, 500)}`;
  if (status === undefined) expect(response.status, label).toBeLessThan(300);
  else expect(response.status, label).toBe(status);
  return response;
}

/**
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
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {ReportUser} user
 */
async function pageAs(browser, testInfo, user) {
  const context = await browser.newContext({ ...testInfo.project.use, storageState: user.state });
  return { context, page: await context.newPage() };
}

test.beforeAll(async ({ browser, playwright }, testInfo) => {
  test.setTimeout(300_000);
  const tag = `${testInfo.project.name
    .replace(/[^a-z0-9]/gi, '')
    .toUpperCase()
    .slice(-5)}${Date.now().toString(36).slice(-4).toUpperCase()}`;
  const root = await apiAs(playwright, testInfo, ROOT_STATE);
  const rootPassword = readRoot().password;

  /** @param {string} prefix @param {string[]} roles @returns {Promise<ReportUser>} */
  const user = async (prefix, roles) => {
    const username = `e2e.${prefix}.${tag.toLowerCase()}`.slice(0, 32);
    // POS operators must be linked to an employee (ADR 040 item 3).
    const employeeId = roles.includes('SUPERVISOR') ? await createEmployee(root, `${tag}${prefix}`) : null;
    const created = await call(root, 'post', '/users', {
      data: {
        username,
        display_name: `E2E ${prefix} ${tag}`,
        roles,
        initial_password: 'generated',
        reason: 'Spec 11 end-to-end test account (synthetic).',
        ...(employeeId ? { employee_id: employeeId } : {}),
      },
      status: 201,
      password: rootPassword,
    });
    const context = await browser.newContext({ ...testInfo.project.use });
    const page = await context.newPage();
    const oneTime = String(created.body.meta.one_time_password);
    await signIn(page, username, oneTime);
    await changeForcedPassword(page, oneTime, PASSWORD);
    await expect(page.getByRole('dialog', { name: 'Privacy notice' }).or(page.locator('.mfa-key__value'))).toBeVisible({
      timeout: 20_000,
    });
    if (/\/login\/enroll-mfa/.test(page.url())) await enrollMfa(page);
    await acknowledgePrivacyNotice(page);
    const state = join(AUTH_DIR, `${username}.json`);
    await context.storageState({ path: state });
    await context.close();
    return { id: created.body.data.id, username, state };
  };

  const terminal = async (/** @type {string} */ suffix) =>
    (
      await call(root, 'post', '/catalog/terminals', {
        data: { code: `R${tag}${suffix}`.slice(0, 16), name: `Reports ${tag} ${suffix}` },
        status: 201,
      })
    ).body.data.id;
  const mine = await terminal('A');
  const other = await terminal('B');
  const supervisor = await user('rsv', ['SUPERVISOR']);
  const auditor = await user('rau', ['AUDITOR']);
  await call(root, 'put', `/catalog/terminals/${mine}/users`, { data: { user_ids: [supervisor.id] } });
  await root.dispose();
  world = { supervisor, auditor, mine, other };
});

test('a Supervisor reads only their own terminals', async ({ playwright }, testInfo) => {
  const api = await apiAs(playwright, testInfo, world.supervisor.state);
  await call(api, 'get', `/reports/sales/daily?filter[terminal]=${world.mine}&filter[preset]=this_month`);
  const refused = await call(api, 'get', `/reports/sales/daily?filter[terminal]=${world.other}`, { status: 403 });
  expect(refused.body.code).toBe('TERMINAL_OUT_OF_SCOPE');
  await call(api, 'get', '/reports/payroll/ytd', { status: 403 });
  await api.dispose();
});

test('a CSV export is queued, becomes ready and downloads; another user gets 404', async ({ playwright }, testInfo) => {
  test.setTimeout(120_000);
  const api = await apiAs(playwright, testInfo, world.auditor.state);
  await call(api, 'post', '/reports/exports', {
    data: { report: 'sales.daily', format: 'csv', params: {} },
    status: 422,
    password: PASSWORD, // the step-up is checked before the body
  });
  const created = await call(api, 'post', '/reports/exports', {
    data: {
      report: 'sales.daily',
      format: 'csv',
      reason: 'Month-end check (synthetic).',
      params: { filter: { preset: 'this_month' } },
    },
    status: 202,
    password: PASSWORD,
  });
  const id = created.body.data.id;
  await expect
    .poll(async () => (await call(api, 'get', `/reports/exports/${id}`)).body.data.status, {
      timeout: 60_000,
      intervals: [1_000, 2_000],
    })
    .toBe('ready');
  const file = await send(api, 'get', `/reports/exports/${id}/download`);
  expect(file.status).toBe(200);
  expect(file.headers['content-type']).toContain('text/csv');
  expect(file.text.split('\r\n')[0]).toContain('date');
  await api.dispose();

  const stranger = await apiAs(playwright, testInfo, world.supervisor.state);
  expect((await send(stranger, 'get', `/reports/exports/${id}/download`)).status).toBe(404);
  expect((await send(stranger, 'get', `/reports/exports/${id}`)).status).toBe(404);
  await stranger.dispose();
});

test('a print export opens a watermarked print view that fits A4 landscape', async ({
  browser,
  playwright,
}, testInfo) => {
  const api = await apiAs(playwright, testInfo, world.auditor.state);
  const created = await call(api, 'post', '/reports/exports', {
    data: {
      report: 'employees.headcount',
      format: 'pdf',
      reason: 'Board pack (synthetic).',
      params: { filter: { preset: 'this_month' } },
    },
    status: 201,
    password: PASSWORD,
  });
  await api.dispose();
  const { context, page } = await pageAs(browser, testInfo, world.auditor);
  await open(page, `/reports/exports/${created.body.data.id}/print`);
  await expect(page.locator('[data-watermark]')).toContainText(`Exported by E2E rau`);
  await expectPageBaseline(page);
  // A4 landscape at 96 dpi less 12 mm margins: about 1032 × 703 CSS px of printable area.
  await page.setViewportSize({ width: 1032, height: 703 });
  await page.emulateMedia({ media: 'print' });
  await expectNoHorizontalOverflow(page);
  await expect(page.locator('.app__side')).toBeHidden();
  await context.close();
});

test('an access review is started, decided and signed off', async ({ browser, playwright }, testInfo) => {
  test.setTimeout(180_000);
  const api = await apiAs(playwright, testInfo, world.auditor.state);
  const list = await call(api, 'get', '/reports/access-reviews');
  const open_ = list.body.data.find((/** @type {any} */ r) => r.status === 'in_progress');
  const reviewId = open_
    ? open_.id
    : (await call(api, 'post', '/reports/access-reviews', { status: 201 })).body.data.id;
  let review = await call(api, 'get', `/reports/access-reviews/${reviewId}`);
  const items = /** @type {any[]} */ (review.body.data.items);
  const others = items.filter((i) => i.user_id !== world.auditor.id && i.decision === 'pending');
  for (let i = 0; i < others.length; i += 100) {
    review = await call(api, 'patch', `/reports/access-reviews/${reviewId}`, {
      data: {
        items: others.slice(i, i + 100).map((item) => ({
          user_id: item.user_id,
          decision: item.flags.length > 0 ? 'disable' : 'keep',
          comment: item.flags.length > 0 ? 'Separated employee (synthetic).' : null,
        })),
      },
      ifMatch: review.headers.etag,
    });
  }
  // The reviewer's own account is decided by someone else (the Super Admin).
  const root = await apiAs(playwright, testInfo, ROOT_STATE);
  const fresh = await call(root, 'get', `/reports/access-reviews/${reviewId}`);
  if (
    fresh.body.data.items.some((/** @type {any} */ i) => i.user_id === world.auditor.id && i.decision === 'pending')
  ) {
    await call(root, 'patch', `/reports/access-reviews/${reviewId}`, {
      data: { items: [{ user_id: world.auditor.id, decision: 'keep', comment: null }] },
      ifMatch: fresh.headers.etag,
    });
  }
  await root.dispose();
  const own = await send(api, 'patch', `/reports/access-reviews/${reviewId}`, {
    data: { items: [{ user_id: world.auditor.id, decision: 'keep' }] },
    ifMatch: (await call(api, 'get', `/reports/access-reviews/${reviewId}`)).headers.etag,
  });
  expect(own.body.code).toBe('ACCESS_REVIEW_SELF_DECISION');

  const { context, page } = await pageAs(browser, testInfo, world.auditor);
  await open(page, `/reports/access-reviews/${reviewId}`);
  const main = page.locator('main#main');
  await expect(main.locator('[data-pending-count]')).toHaveText('0');
  await expectPageBaseline(page);
  await main.getByRole('button', { name: 'Sign off review' }).click();
  const stepUp = page.getByRole('dialog', { name: "Confirm it's you" });
  const done = main.getByText("This record can't change.", { exact: false });
  await expect(stepUp.or(done).first()).toBeVisible({ timeout: 15_000 });
  if (await stepUp.isVisible()) {
    await stepUp.getByLabel('Password').fill(PASSWORD);
    await stepUp.getByRole('button', { name: 'Confirm' }).click();
  }
  await expect(done).toBeVisible();
  await expect(main.getByRole('button', { name: 'Sign off review' })).toHaveCount(0);
  await context.close();
  await api.dispose();
});

test('every report page passes the baseline', async ({ browser }, testInfo) => {
  test.setTimeout(180_000);
  const { context, page } = await pageAs(browser, testInfo, world.auditor);
  const main = page.locator('main#main');
  for (const [path, heading] of [
    ['/', 'Dashboard'],
    ['/reports', 'Reports'],
    ['/reports/sales', 'Sales reports'],
    ['/reports/employees', 'Employee reports'],
    ['/reports/payroll', 'Payroll reports'],
    ['/reports/access-reviews', 'Access reviews'],
    ['/reports/exports', 'My exports'],
  ]) {
    await open(page, path);
    await expect(main.locator('h1')).toHaveText(heading);
    await expect(main.locator('[aria-busy="true"]')).toHaveCount(0, { timeout: 15_000 });
    await expectPageBaseline(page);
  }
  // Each sales tab, including the heatmap: tables scroll inside their own region, never the page.
  await open(page, '/reports/sales');
  const tabs = main.getByRole('tab');
  for (let i = 0; i < (await tabs.count()); i++) {
    await tabs.nth(i).click();
    await expect(main.locator('[role="tabpanel"]:visible [aria-busy="true"]')).toHaveCount(0, { timeout: 15_000 });
    await expectPageBaseline(page);
  }
  await expect(main.locator('table[data-heatmap] tbody td')).toHaveCount(7 * 24);
  await context.close();
});
