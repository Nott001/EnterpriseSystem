// @ts-check
/**
 * Spec 09 POS register, in every project (synthetic data only). Each project builds its own world with the
 * Super Admin's session: a published VAT-inclusive profile (three products, a Senior discount, cash and card),
 * two terminals, two cashiers and an administrator (who authorizes, ADR 042) made through the API, each onboarded once.
 *
 * - Acceptance (keyboard only): open a shift → add 3 items by search and tiles → apply Senior → split the
 *   payment → print the receipt → close the shift with a denomination count and re-auth.
 * - Acceptance (idempotency): pressing Complete and F8 together makes exactly one sale; the API replays the
 *   same key with the same receipt.
 * - Acceptance (tampered price): a profile republished with a new price mid-sale gives 409 PRICE_CHANGED; the
 *   register moves the cart onto the new version and the sale completes at the new total.
 * - Acceptance (BOLA): a cashier of another terminal can't open this terminal's sale, receipt or shift.
 * - Void with a supervisor approval on the cashier's terminal.
 * - Tile tap → totals within 100 ms (local calculation); every register screen passes the baseline.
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
  createUser,
  enrollMfa,
  expectPageBaseline,
  freshTotp,
  open,
  readRoot,
  reauthIfAsked,
  signIn,
} from './helpers.js';

test.describe.configure({ mode: 'serial' });

const PASSWORD = 'amber harbor quiet lantern seven';
const ORIGIN = process.env.E2E_BASE_URL ?? 'https://localhost';

/**
 * @typedef {{ username: string, state: string, secret: string | null, id: string }} PosUser
 * @typedef {{ tag: string, profileId: string, pageId: string, t1: string, t2: string, burger: any, fries: any, cola: any,
 *   cashier: PosUser, other: PosUser, supervisor: PosUser }} World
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
 * JSON as a signed-in API context (session cookie, XSRF and Origin, as the SPA sends them).
 * @param {import('@playwright/test').APIRequestContext} request
 * @param {'get' | 'post' | 'put' | 'patch'} method
 * @param {string} path
 * @param {{ data?: unknown, status?: number, ifMatch?: string, key?: string }} [options]
 */
async function call(request, method, path, { data, status = 200, ifMatch, key } = {}) {
  const state = await request.storageState();
  const xsrf = state.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  /** @type {Record<string, string>} */
  const headers = {
    Accept: 'application/json',
    Origin: ORIGIN,
    Referer: `${ORIGIN}/`,
    'X-XSRF-TOKEN': decodeURIComponent(xsrf),
  };
  if (method !== 'get') headers['Idempotency-Key'] = key ?? randomUUID();
  if (ifMatch) headers['If-Match'] = ifMatch;
  const response = await request[method](`/api/v1${path}`, { headers, data });
  expect(response.status(), `${method.toUpperCase()} ${path}: ${await response.text()}`).toBe(status);
  const text = await response.text();
  return { body: text ? JSON.parse(text) : null, headers: response.headers() };
}

/**
 * First sign-in of a cashier or supervisor: forced change, MFA only if the role requires it, privacy notice.
 * Saves the signed-in state for later tests.
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {string} username
 * @param {string} oneTime
 */
async function onboard(browser, testInfo, username, oneTime) {
  const context = await browser.newContext({ ...testInfo.project.use, baseURL: testInfo.project.use.baseURL });
  const page = await context.newPage();
  await signIn(page, username, oneTime);
  await changeForcedPassword(page, oneTime, PASSWORD);
  const notice = page.getByRole('dialog', { name: 'Privacy notice' });
  await expect(notice.or(page.locator('.mfa-key__value'))).toBeVisible({ timeout: 20_000 });
  const secret = /\/login\/enroll-mfa/.test(page.url()) ? await enrollMfa(page) : null;
  await acknowledgePrivacyNotice(page);
  const me = await call(context.request, 'get', '/auth/me');
  const state = join(AUTH_DIR, `${username}.json`);
  await context.storageState({ path: state });
  await context.close();
  return { username, state, secret, id: String(me.body.data.user.id) };
}

/**
 * A page signed in as a POS user, with window.print recorded instead of opening a dialog.
 * @param {import('@playwright/test').Browser} browser
 * @param {import('@playwright/test').TestInfo} testInfo
 * @param {PosUser} user
 */
async function posPage(browser, testInfo, user) {
  const context = await browser.newContext({ ...testInfo.project.use, storageState: user.state });
  await context.addInitScript(() => {
    /** @type {any} */ (window).__printed = [];
    window.print = () => {
      /** @type {any} */ (window).__printed.push(document.querySelector('.pos-print-root')?.textContent ?? '');
    };
  });
  return { context, page: await context.newPage() };
}

/**
 * Publishes the profile as the Super Admin; re-authenticates only when the server asks (the reauth endpoint is
 * rate limited, and one re-auth covers the following projects for a while).
 * @param {import('@playwright/test').APIRequestContext} root
 * @param {string} profileId
 * @param {string} note
 */
async function publish(root, profileId, note) {
  const send = async () => {
    const etag = (await call(root, 'get', `/catalog/profiles/${profileId}`)).body.meta.etag;
    const state = await root.storageState();
    const xsrf = state.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
    return root.post(`/api/v1/catalog/profiles/${profileId}/publish`, {
      headers: {
        Accept: 'application/json',
        Origin: ORIGIN,
        Referer: `${ORIGIN}/`,
        'X-XSRF-TOKEN': decodeURIComponent(xsrf),
        'Idempotency-Key': randomUUID(),
        'If-Match': etag,
      },
      data: { note },
    });
  };
  let response = await send();
  if (response.status() === 401) {
    await call(root, 'post', '/auth/reauth', { data: { password: readRoot().password } });
    response = await send();
  }
  expect(response.status(), await response.text()).toBe(201);
}

/** WebKit tabs only to text fields unless a macOS setting is on; Alt+Tab reaches every control. */
const tabKey = (/** @type {string} */ browserName) => (browserName === 'webkit' ? 'Alt+Tab' : 'Tab');

/**
 * Presses Tab (or Shift+Tab) until the focused control's name matches: its aria-label, its text or its label.
 * @param {import('@playwright/test').Page} page
 * @param {RegExp} name
 * @param {string} key
 * @param {{ back?: boolean }} [options]
 */
async function tabTo(page, name, key, { back = false } = {}) {
  for (let i = 0; i < 80; i++) {
    await page.keyboard.press(back ? `Shift+${key}` : key);
    const label = await page.evaluate(() => {
      const el = /** @type {HTMLInputElement | null} */ (document.activeElement);
      if (!el) return '';
      const labelText = el.labels?.[0]?.textContent ?? '';
      return `${el.getAttribute('aria-label') ?? ''} ${el.textContent ?? ''} ${labelText}`.replace(/\s+/g, ' ').trim();
    });
    if (name.test(label)) return;
  }
  throw new Error(`Tab never reached ${name}`);
}

/** @param {import('@playwright/test').Page} page @param {string} label */
const totalOf = (page, label) => page.locator(`pos-cart [data-total-of="${label}"]`);

test.beforeAll(async ({ browser, playwright }, testInfo) => {
  test.setTimeout(300_000);
  const tag = runTag(testInfo);
  const root = await playwright.request.newContext({
    baseURL: testInfo.project.use.baseURL,
    ignoreHTTPSErrors: true,
    storageState: ROOT_STATE,
  });

  /** @param {string} sku @param {string} name @param {number} price @param {string | null} barcode */
  const product = async (sku, name, price, barcode = null) =>
    (
      await call(root, 'post', '/catalog/products', {
        data: { type: 'item', sku: `${tag}-${sku}`, name: `${name} ${tag}`, base_price_centavos: price, barcode },
        status: 201,
      })
    ).body.data;
  const burger = await product('BRG', 'Burger', 11_200);
  const fries = await product('FRY', 'Fries', 5_000);
  const cola = await product('COLA', 'Cola', 4_000, `48${Date.now().toString().slice(-11)}`);
  const senior = (
    await call(root, 'post', '/catalog/discount-types', {
      data: {
        code: `SC_${tag}`,
        kind: 'statutory_senior_pwd',
        name: `Senior ${tag}`,
        rate_ppm: 200_000,
        requires_reference: true,
        active: true,
      },
      status: 201,
    })
  ).body.data;
  const profile = (
    await call(root, 'post', '/catalog/profiles', {
      data: {
        name: `Diner ${tag}`,
        tax_mode: 'vat_inclusive',
        vat_ppm: 120_000,
        payment_methods: ['CASH', 'CARD_EXTERNAL'],
        discount_type_ids: [senior.id],
        receipt_footer: 'Thank you (synthetic test receipt)',
      },
      status: 201,
    })
  ).body.data;
  const page = (
    await call(root, 'post', `/catalog/profiles/${profile.id}/pages`, { data: { name: 'Meals' }, status: 201 })
  ).body.data;
  await call(root, 'put', `/catalog/pages/${page.id}/items`, {
    data: { items: [{ product_id: burger.id }, { product_id: fries.id }, { product_id: cola.id }] },
    ifMatch: page.etag,
  });
  await publish(root, profile.id, 'e2e');

  const t1 = (
    await call(root, 'post', '/catalog/terminals', {
      data: { code: `A${tag}`.slice(0, 16), name: `Front ${tag}` },
      status: 201,
    })
  ).body.data;
  const t2 = (
    await call(root, 'post', '/catalog/terminals', {
      data: { code: `B${tag}`.slice(0, 16), name: `Back ${tag}` },
      status: 201,
    })
  ).body.data;
  for (const t of [t1, t2]) {
    await call(root, 'put', `/catalog/terminals/${t.id}/profiles`, {
      data: { profiles: [{ profile_id: profile.id, is_default: true }] },
    });
  }

  const name = (/** @type {string} */ p) => `e2e.${p}.${tag}`.toLowerCase().slice(0, 32);
  /** @type {Record<string, PosUser>} */
  const users = {};
  for (const [key, role, display] of [
    ['cashier', 'CASHIER', 'E2E Cashier'],
    ['other', 'CASHIER', 'E2E Cashier Two'],
    ['supervisor', 'ADMIN', 'E2E Administrator'],
  ]) {
    // POS accounts must be linked to an employee (ADR 040 item 3).
    const employeeId = await createEmployee(root, `${tag}${key}`);
    const oneTime = await createUser(root, { username: name(key), displayName: display, roles: [role], employeeId });
    users[key] = await onboard(browser, testInfo, name(key), oneTime);
  }
  await call(root, 'put', `/catalog/terminals/${t1.id}/users`, {
    data: { user_ids: [users.cashier.id, users.supervisor.id] },
  });
  await call(root, 'put', `/catalog/terminals/${t2.id}/users`, { data: { user_ids: [users.other.id] } });
  await root.dispose();
  world = {
    tag,
    profileId: profile.id,
    pageId: page.id,
    t1: t1.id,
    t2: t2.id,
    burger,
    fries,
    cola,
    cashier: users.cashier,
    other: users.other,
    supervisor: users.supervisor,
  };
});

test('keyboard only: open a shift, sell 3 items with Senior and a split payment, print, close the shift', async ({
  browser,
  browserName,
}, testInfo) => {
  test.setTimeout(180_000);
  const key = tabKey(browserName);
  const { context, page } = await posPage(browser, testInfo, world.cashier);
  await open(page, '/pos');

  // Open the shift: Tab from the start of the page to the float field.
  const float = page.getByRole('textbox', { name: /Opening float/ });
  await expect(float).toBeVisible();
  await expectPageBaseline(page);
  await tabTo(page, /^Opening float/, key);
  await expect(float).toBeFocused();
  await page.keyboard.type('2000');
  await page.keyboard.press('Enter');
  await expect(page.getByText(`Shift open · Front ${world.tag}`)).toBeVisible();
  await expectPageBaseline(page);

  // 1. Search by name (F2).
  await page.keyboard.press('F2');
  await expect(page.getByRole('searchbox', { name: /Search product/ })).toBeFocused();
  await page.keyboard.type(`Burger ${world.tag}`);
  await page.keyboard.press('Enter');
  await expect(totalOf(page, 'Total')).toHaveText('₱112.00');

  // 2. A tile, reached from search with Tab (the grid is one stop) and the arrow keys.
  await page.keyboard.press('F2');
  await tabTo(page, new RegExp(`Burger ${world.tag}`), key);
  await page.keyboard.press('ArrowRight');
  await expect(page.locator('pos-tile-grid button:focus')).toContainText(`Fries ${world.tag}`);
  await page.keyboard.press('Enter');
  await expect(totalOf(page, 'Total')).toHaveText('₱162.00');

  // 3. A barcode scan (the scanner types the code and Enter).
  await page.keyboard.press('F2');
  await page.keyboard.type(world.cola.barcode);
  await page.keyboard.press('Enter');
  await expect(totalOf(page, 'Total')).toHaveText('₱202.00');

  // Senior on the burger, with the ID number: ₱112.00 → ₱100.00 VAT-exclusive − 20% = ₱80.00.
  await tabTo(page, new RegExp(`Discount for Burger ${world.tag}`), key);
  await page.keyboard.press('Enter');
  const discount = page.getByRole('dialog', { name: 'Discount' });
  await expect(discount).toBeVisible();
  await expectPageBaseline(page);
  await discount.getByRole('radio', { name: /Senior/ }).focus();
  await page.keyboard.press('Space');
  await page.keyboard.press(key);
  await page.keyboard.type('SC-0001234');
  await page.keyboard.press('Enter');
  await expect(discount).toBeHidden();
  await expect(totalOf(page, 'Total')).toHaveText('₱170.00');
  await expect(totalOf(page, 'VAT-exempt sales')).toHaveText('₱80.00');

  // Split: ₱50.00 by card, then cash. F4 goes to the payment entry.
  await page.keyboard.press('F4');
  await tabTo(page, /^Card$/, key, { back: true });
  await page.keyboard.press('Enter');
  const amount = page.getByRole('textbox', { name: /^Amount/ });
  await expect(amount).toBeFocused();
  await page.keyboard.press('ControlOrMeta+a');
  await page.keyboard.type('50');
  await tabTo(page, /^Last 4 digits/, key);
  await page.keyboard.type('4242');
  await tabTo(page, /^Approval or reference code/, key);
  await page.keyboard.type('APPR-77');
  await page.keyboard.press('Enter');
  await expect(page.getByRole('list', { name: 'Payments added' })).toContainText('₱50.00');
  await tabTo(page, /^Cash$/, key, { back: true });
  await page.keyboard.press('Enter');
  await expect(page.getByRole('textbox', { name: 'Cash received' })).toBeFocused();
  await page.keyboard.type('200');
  await expect(page.locator('[data-change]')).toHaveText('₱80.00');
  await expectPageBaseline(page);
  await page.keyboard.press('F8');

  const receipt = page.getByRole('dialog', { name: 'Sale complete' });
  await expect(receipt).toBeVisible({ timeout: 15_000 });
  await expect(receipt).toContainText('₱80.00');
  await expect(receipt.locator('pos-receipt')).toContainText('SC_');
  await expect(receipt.locator('pos-receipt')).toContainText('••••1234');
  await expect(receipt.locator('pos-receipt')).toContainText('This is not an official receipt.');
  await expectPageBaseline(page);
  await tabTo(page, /^Print receipt$/, key);
  await page.keyboard.press('Enter');
  await expect.poll(() => page.evaluate(() => /** @type {any} */ (window).__printed.length)).toBe(1);
  expect(await page.evaluate(() => /** @type {any} */ (window).__printed[0])).toContain(
    'Thank you (synthetic test receipt)',
  );
  await page.keyboard.press('Escape');
  await expect(receipt).toBeHidden();

  // Close: expected cash ₱2,000 + ₱120 = ₱2,120.00, counted as 2 × ₱1,000, 1 × ₱100, 1 × ₱20.
  await tabTo(page, /^Close shift$/, key, { back: true });
  await page.keyboard.press('Enter');
  const close = page.getByRole('dialog', { name: 'Close shift' });
  await expect(close).toContainText('₱2,120.00');
  for (const [label, count] of [
    ['₱1,000', '2'],
    ['₱100', '1'],
    ['₱20', '1'],
  ]) {
    await close.getByRole('textbox', { name: `Count of ${label}`, exact: true }).focus();
    await page.keyboard.type(count);
  }
  await expect(close.locator('[data-variance]')).toHaveText('₱0.00');
  await expectPageBaseline(page);
  await page.keyboard.press('Enter');
  const z = page.getByRole('dialog', { name: /Z-reading/ });
  await reauthIfAsked(page, PASSWORD, z);
  await expect(z).toContainText('₱2,120.00');
  await expectPageBaseline(page);
  await tabTo(page, /^Done$/, key);
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { name: 'Open a shift' })).toBeVisible();
  await context.close();
});

test('one sale however often Complete is pressed; the API replays the same key with the same receipt', async ({
  browser,
}, testInfo) => {
  test.setTimeout(120_000);
  const { context, page } = await posPage(browser, testInfo, world.cashier);
  await open(page, '/pos');
  await page.getByRole('textbox', { name: /Opening float/ }).fill('1000');
  await page.getByRole('button', { name: 'Open shift' }).click();
  await page.locator('pos-tile-grid button', { hasText: `Fries ${world.tag}` }).click();
  await page.getByRole('textbox', { name: 'Cash received' }).fill('50');
  const complete = page.locator('[data-complete]');
  await expect(complete).toBeEnabled();
  // Two taps and F8 in the same moment, before the page can re-render.
  await complete.evaluate((button) => {
    /** @type {HTMLButtonElement} */ (button).click();
    /** @type {HTMLButtonElement} */ (button).click();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'F8', bubbles: true }));
  });
  await expect(page.getByRole('dialog', { name: 'Sale complete' })).toBeVisible({ timeout: 15_000 });
  const shift = (await call(context.request, 'get', '/pos/shifts/current')).body.data;
  const sales = (await call(context.request, 'get', `/pos/sales?filter[shift]=${shift.id}`)).body.data;
  expect(sales).toHaveLength(1);
  await page.keyboard.press('Escape');

  const body = {
    profile_id: world.profileId,
    lines: [{ product_id: world.fries.id, page_id: world.pageId, qty: 1 }],
    payments: [{ method: 'CASH', amount_centavos: 5_000 }],
    expected_amount_due_centavos: 5_000,
  };
  const key = randomUUID();
  const first = await call(context.request, 'post', '/pos/sales', { data: body, key, status: 201 });
  const again = await call(context.request, 'post', '/pos/sales', { data: body, key, status: 201 });
  expect(again.body.data.receipt_no).toBe(first.body.data.receipt_no);
  expect(again.headers['idempotent-replayed']).toBe('true');
  await context.close();
});

test('a price republished mid-sale gives 409 PRICE_CHANGED and the sale completes at the new total', async ({
  browser,
  playwright,
}, testInfo) => {
  test.setTimeout(120_000);
  const { context, page } = await posPage(browser, testInfo, world.cashier);
  await open(page, '/pos');
  await page.locator('pos-tile-grid button', { hasText: `Burger ${world.tag}` }).click();
  await expect(totalOf(page, 'Total')).toHaveText('₱112.00');

  // The tampered (stale) price: the server re-prices from the newly published snapshot.
  const root = await playwright.request.newContext({
    baseURL: testInfo.project.use.baseURL,
    ignoreHTTPSErrors: true,
    storageState: ROOT_STATE,
  });
  const page_ = (await call(root, 'get', `/catalog/profiles/${world.profileId}/pages`)).body.data[0];
  await call(root, 'put', `/catalog/pages/${world.pageId}/items`, {
    data: {
      items: [
        { product_id: world.burger.id, price_override_centavos: 12_000 },
        { product_id: world.fries.id },
        { product_id: world.cola.id },
      ],
    },
    ifMatch: page_.etag,
  });
  await publish(root, world.profileId, 'price change (e2e)');
  await root.dispose();

  await page.getByRole('textbox', { name: 'Cash received' }).fill('200');
  await page.locator('[data-complete]').click();
  const alert = page.locator('[data-page-alert]');
  await expect(alert).toContainText('₱120.00');
  await expect(totalOf(page, 'Total')).toHaveText('₱120.00');
  await expectPageBaseline(page);
  await page.getByRole('textbox', { name: 'Cash received' }).fill('200');
  await page.locator('[data-complete]').click();
  await expect(page.getByRole('dialog', { name: 'Sale complete' })).toContainText('₱80.00');
  await context.close();
});

test('a void needs a supervisor approval on the terminal; another terminal cannot see the sale (BOLA)', async ({
  browser,
}, testInfo) => {
  test.setTimeout(120_000);
  const { context, page } = await posPage(browser, testInfo, world.cashier);
  await open(page, '/pos');
  const shift = (await call(context.request, 'get', '/pos/shifts/current')).body.data;
  const sales = (await call(context.request, 'get', `/pos/sales?filter[shift]=${shift.id}`)).body.data;
  const sale = sales.find((/** @type {any} */ s) => s.status === 'completed');

  await page.getByRole('button', { name: 'Sales', exact: true }).click();
  const lookup = page.getByRole('dialog', { name: 'Sales' });
  await expect(lookup.getByRole('button', { name: `Void ${sale.receipt_no}` })).toBeVisible();
  await expectPageBaseline(page);
  await lookup.getByRole('button', { name: `Void ${sale.receipt_no}` }).click();
  const voiding = page.getByRole('dialog', { name: 'Void sale' });
  await voiding.getByRole('textbox', { name: /^Reason/ }).fill('Rang up the wrong order (e2e)');
  await voiding.getByRole('button', { name: 'Void sale' }).click();
  const approval = page.getByRole('dialog', { name: 'Supervisor approval' });
  await approval.getByRole('textbox', { name: /Supervisor username/ }).fill(world.supervisor.username);
  await approval.getByLabel(/^Password/).fill(PASSWORD);
  if (world.supervisor.secret)
    await approval.getByRole('textbox', { name: /Authenticator code/ }).fill(await freshTotp(world.supervisor.secret));
  await expectPageBaseline(page);
  await approval.getByRole('button', { name: 'Approve' }).click();
  await expect(page.getByText(`Sale ${sale.receipt_no} voided.`).first()).toBeVisible({ timeout: 15_000 });

  // BOLA: the other cashier works on another terminal.
  const other = await posPage(browser, testInfo, world.other);
  await open(other.page, '/pos');
  await call(other.context.request, 'get', `/pos/sales/${sale.id}`, { status: 404 });
  await call(other.context.request, 'get', `/pos/sales/${sale.id}/receipt`, { status: 404 });
  await call(other.context.request, 'post', `/pos/shifts/${shift.id}/x-reading`, { status: 404 });
  await call(other.context.request, 'post', '/pos/context/terminal', { data: { terminal_id: world.t1 }, status: 403 });
  await other.context.close();
  await context.close();
});

test('a tile tap updates the totals within 100 ms (local calculation)', async ({ browser }, testInfo) => {
  const { context, page } = await posPage(browser, testInfo, world.cashier);
  await open(page, '/pos');
  await expect(page.locator('pos-tile-grid button').first()).toBeVisible();
  const elapsed = await page.evaluate(async (name) => {
    const button = /** @type {HTMLButtonElement} */ (
      [...document.querySelectorAll('pos-tile-grid button')].find((b) => (b.textContent ?? '').includes(name))
    );
    const total = () => document.querySelector('pos-cart [data-total-of="Total"]')?.textContent ?? '';
    const before = total();
    const start = performance.now();
    button.click();
    while (total() === before) await new Promise((r) => requestAnimationFrame(r));
    return performance.now() - start;
  }, `Cola ${world.tag}`);
  expect(elapsed).toBeLessThan(100);
  await context.close();
});
