// @ts-check
/**
 * Shared e2e checks (ADR 008, ADR 011). Every UI page runs these in every Playwright project.
 */
import { createHmac, randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

export const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/** Paths of the pages this spec ships (the gallery only exists in gallery builds). */
export const ERROR_PAGES = [
  { path: '/401', heading: 'Please sign in', action: 'Go to home' },
  { path: '/403', heading: "You don't have access to this page", action: 'Go to home' },
  { path: '/404', heading: 'Page not found', action: 'Go to home' },
  { path: '/419', heading: 'Your session expired', action: 'Try again' },
  { path: '/429', heading: 'Too many requests', action: 'Try again' },
  { path: '/500', heading: 'Something went wrong', action: 'Try again' },
];

/**
 * Loads a page and waits until the router has rendered its h1.
 * @param {import('@playwright/test').Page} page
 * @param {string} path
 */
export async function open(page, path) {
  await page.goto(path);
  await expect(page.locator('main#main h1')).toBeVisible();
  // main.js resets focus after the router starts; wait for that before any key press.
  await expect(page.locator('html[data-app-ready]')).toBeAttached();
}

/**
 * axe-core with the WCAG 2.0–2.2 A/AA tags: zero violations.
 * @param {import('@playwright/test').Page} page
 */
export async function expectNoA11yViolations(page) {
  // Check the settled page: axe samples colours, so a dialog or drawer still fading in reads as low contrast.
  // Endless animations (spinners) are left alone.
  await page.evaluate(() =>
    Promise.all(
      document
        .getAnimations()
        .filter((a) => a.effect?.getComputedTiming().endTime !== Infinity)
        .map((a) => a.finished.catch(() => undefined)),
    ),
  );
  const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze();
  const violations = results.violations.map((v) => ({
    id: v.id,
    help: v.help,
    targets: v.nodes.map((n) => n.target.join(' ')),
  }));
  expect(violations).toEqual([]);
}

/**
 * Every visible interactive element is at least 44×44 CSS px (WCAG 2.5.8, ADR 008).
 * Exceptions: inline text links (no class) whose nearest block ancestor is a `p` or `li` of
 * running text; tab panels, which take `tabindex="0"` for keyboard reading only (WAI-ARIA tabs
 * pattern) and are not pointer targets. Checkboxes and radios are measured by their label row, because clicking the
 * label activates the control (the label is part of the target).
 * @param {import('@playwright/test').Page} page
 */
export async function expectTargetsAtLeast44(page) {
  const offenders = await page.evaluate(() => {
    const selector = 'a, button, input, select, textarea, [role=button], [role=tab], [tabindex="0"]';
    const blockDisplays = new Set(['block', 'flex', 'grid', 'list-item', 'table', 'table-cell', 'flow-root']);
    /** @param {Element} el */
    const describe = (el) => {
      const id = el.id ? `#${el.id}` : '';
      const cls = el.getAttribute('class') ? `.${el.getAttribute('class')?.trim().split(/\s+/).join('.')}` : '';
      const name = (el.getAttribute('aria-label') ?? el.textContent ?? '').trim().slice(0, 40);
      return `${el.tagName.toLowerCase()}${id}${cls} "${name}"`;
    };
    /** @param {Element} el */
    const isInlineTextLink = (el) => {
      if (el.tagName !== 'A' || el.hasAttribute('class')) return false;
      let parent = el.parentElement;
      while (parent && !blockDisplays.has(getComputedStyle(parent).display)) parent = parent.parentElement;
      return Boolean(parent && (parent.tagName === 'P' || parent.tagName === 'LI'));
    };
    /** @type {string[]} */
    const out = [];
    for (const el of Array.from(document.querySelectorAll(selector))) {
      if (!el.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true })) continue;
      if (el.closest('.visually-hidden, [inert]')) continue;
      if (isInlineTextLink(el)) continue;
      if (el.getAttribute('role') === 'tabpanel') continue;
      /** @type {Element} */
      let target = el;
      if (el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio')) {
        target = el.labels?.[0] ?? el.closest('label') ?? el;
      }
      const box = target.getBoundingClientRect();
      if (box.width < 44 - 0.5 || box.height < 44 - 0.5) {
        out.push(`${describe(el)} is ${Math.round(box.width)}x${Math.round(box.height)}`);
      }
    }
    return out;
  });
  expect(offenders).toEqual([]);
}

/**
 * The page itself never scrolls sideways (only labelled table regions may).
 * @param {import('@playwright/test').Page} page
 */
export async function expectNoHorizontalOverflow(page) {
  const { scrollWidth, innerWidth } = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
  expect(scrollWidth, 'page scrolls horizontally').toBeLessThanOrEqual(innerWidth);
}

/**
 * Runs the three per-page checks.
 * @param {import('@playwright/test').Page} page
 */
export async function expectPageBaseline(page) {
  await expectNoHorizontalOverflow(page);
  await expectTargetsAtLeast44(page);
  await expectNoA11yViolations(page);
}

/**
 * @param {import('@playwright/test').Page} page
 */
export function viewportWidth(page) {
  return page.viewportSize()?.width ?? 0;
}

// ---------- Identity (spec 05) ----------

/** Written by `make e2e` (one-time password) and by identity.setup.js (password, MFA secret). Gitignored. */
export const AUTH_DIR = join(dirname(fileURLToPath(import.meta.url)), '.auth');
export const ROOT_FILE = join(AUTH_DIR, 'root.json');
/** The Super Admin's signed-in browser state, saved by identity.setup.js (spec 06: `/` needs a session). */
export const ROOT_STATE = join(AUTH_DIR, 'root-state.json');

/**
 * Signs out through the user menu (spec 06): the menu button is named after the user.
 * @param {import('@playwright/test').Page} page
 * @param {string} displayName
 */
export async function signOut(page, displayName) {
  await page.getByRole('button', { name: displayName, exact: true }).click();
  await page.getByRole('menuitem', { name: 'Sign out' }).click();
  await expect(page).toHaveURL(/\/login/);
}

/** @returns {{ username: string, password: string, secret?: string }} */
export function readRoot() {
  return JSON.parse(readFileSync(ROOT_FILE, 'utf8'));
}

/** @param {{ username: string, password: string, secret?: string }} root */
export function writeRoot(root) {
  mkdirSync(AUTH_DIR, { recursive: true });
  writeFileSync(ROOT_FILE, JSON.stringify(root, null, 2));
}

/** @param {string} base32 */
function base32Decode(base32) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const ch of base32.replace(/[\s=]/g, '').toUpperCase()) {
    const v = alphabet.indexOf(ch);
    if (v < 0) throw new Error(`Not base32: ${ch}`);
    bits += v.toString(2).padStart(5, '0');
  }
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
}

/**
 * RFC 6238 code (SHA-1, 6 digits, 30 s).
 * @param {string} secret base32
 * @param {number} counter
 */
export function totpAt(secret, counter) {
  const msg = Buffer.alloc(8);
  msg.writeBigUInt64BE(BigInt(counter));
  const mac = createHmac('sha1', base32Decode(secret)).update(msg).digest();
  const offset = mac[mac.length - 1] & 0x0f;
  const value = (mac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000;
  return String(value).padStart(6, '0');
}

/**
 * A code from a time step this secret has not used yet: the server refuses a replayed step, and
 * several Playwright projects sign in with the same account. Waits for the next step when needed.
 * @param {string} secret base32
 */
export async function freshTotp(secret) {
  const file = join(AUTH_DIR, `totp-${secret.replace(/\s/g, '').slice(0, 8)}.json`);
  const last = existsSync(file) ? Number(JSON.parse(readFileSync(file, 'utf8')).counter) : -1;
  let counter = Math.floor(Date.now() / 30_000);
  if (counter <= last) {
    await new Promise((r) => setTimeout(r, (last + 1) * 30_000 - Date.now() + 250));
    counter = last + 1;
  }
  mkdirSync(AUTH_DIR, { recursive: true });
  writeFileSync(file, JSON.stringify({ counter }));
  return totpAt(secret, counter);
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} username
 * @param {string} password
 */
export async function signIn(page, username, password) {
  await open(page, '/login');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
}

/**
 * The forced change on /login/change-password.
 * @param {import('@playwright/test').Page} page
 * @param {string} current
 * @param {string} next
 */
export async function changeForcedPassword(page, current, next) {
  await expect(page).toHaveURL(/\/login\/change-password/);
  await expect(page.locator('main#main h1')).toBeVisible();
  await expectPageBaseline(page);
  await page.getByLabel('Current password').fill(current);
  await page.getByLabel('New password', { exact: true }).fill(next);
  await page.getByLabel('Confirm new password').fill(next);
  await page.getByRole('button', { name: /update password|change password/i }).click();
}

/**
 * MFA enrolment on /login/enroll-mfa: reads the setup key, confirms a code, saves the recovery codes.
 * @param {import('@playwright/test').Page} page
 * @returns {Promise<string>} the base32 secret
 */
export async function enrollMfa(page) {
  await expect(page).toHaveURL(/\/login\/enroll-mfa/);
  const key = page.locator('.mfa-key__value');
  await expect(key).toBeVisible();
  await expect(page.locator('.mfa-qr svg')).toBeVisible();
  await expectPageBaseline(page);
  const secret = ((await key.textContent()) ?? '').replace(/\s/g, '');
  await page.getByLabel('6-digit code').fill(await freshTotp(secret));
  await page.getByRole('button', { name: 'Verify and turn on' }).click();
  // Confirming hashes ten recovery codes with Argon2id: seconds on a busy machine.
  await expect(page.getByRole('heading', { name: 'Save your recovery codes' })).toBeVisible({ timeout: 20_000 });
  await expect(page.locator('.recovery-codes__item')).not.toHaveCount(0);
  await expectPageBaseline(page);
  await page.getByLabel('I saved these codes').check();
  await page.getByRole('button', { name: 'Continue' }).click();
  return secret;
}

// ---------- Spec 06: step-up, privacy acknowledgment, users made through the API ----------

/** Notice v1, published once by identity.setup.js; every new user acknowledges it at first sign-in. */
export const NOTICE_V1 = '# Privacy notice\n\nWe keep the personal data in this synthetic test system safe.';

/**
 * Waits for `done`; when the step-up dialog appears first, confirms with the password.
 * @param {import('@playwright/test').Page} page
 * @param {string} password
 * @param {import('@playwright/test').Locator} done
 */
export async function reauthIfAsked(page, password, done) {
  const dialog = page.getByRole('dialog', { name: "Confirm it's you" });
  await expect(dialog.or(done).first()).toBeVisible({ timeout: 15_000 });
  if (await dialog.isVisible()) {
    await dialog.getByLabel('Password').fill(password);
    await dialog.getByRole('button', { name: 'Confirm' }).click();
  }
  await expect(done).toBeVisible({ timeout: 15_000 });
}

/**
 * The privacy notice modal (ADR 026 item 9): checks it, then acknowledges.
 * @param {import('@playwright/test').Page} page
 */
export async function acknowledgePrivacyNotice(page) {
  const modal = page.getByRole('dialog', { name: 'Privacy notice' });
  await expect(modal).toBeVisible({ timeout: 15_000 });
  await expect(modal).toContainText('synthetic test system');
  await expectPageBaseline(page);
  await modal.getByRole('button', { name: 'Acknowledge' }).click();
  await expect(modal).toBeHidden();
}

/**
 * Creates a user with the Super Admin's saved session and returns its one-time password.
 * @param {import('@playwright/test').APIRequestContext} request a context built with ROOT_STATE
 * @param {{ username: string, displayName: string, roles: string[], employeeId?: string }} user
 */
export async function createUser(request, { username, displayName, roles, employeeId }) {
  const state = await request.storageState();
  // Sanctum starts the session only for first-party requests, which it knows by Origin or Referer.
  const origin = process.env.E2E_BASE_URL ?? 'https://localhost';
  const xsrf = state.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  const response = await request.post('/api/v1/users', {
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: `${origin}/`,
      'X-XSRF-TOKEN': decodeURIComponent(xsrf),
      'Idempotency-Key': randomUUID(),
    },
    data: {
      username,
      display_name: displayName,
      roles,
      initial_password: 'generated',
      reason: 'Spec 06 end-to-end test account (synthetic).',
      ...(employeeId ? { employee_id: employeeId } : {}),
    },
  });
  expect(response.status(), await response.text()).toBe(201);
  const body = await response.json();
  return String(body.meta.one_time_password);
}

/**
 * Registers a synthetic employee (with its own department and position) with the Super Admin's saved session and
 * returns its id. POS accounts must be linked to an employee (ADR 040 item 3).
 * @param {import('@playwright/test').APIRequestContext} request a context built with ROOT_STATE
 * @param {string} tag unique per run, letters and digits
 */
export async function createEmployee(request, tag) {
  const state = await request.storageState();
  const origin = process.env.E2E_BASE_URL ?? 'https://localhost';
  const xsrf = state.cookies.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  const post = async (/** @type {string} */ path, /** @type {Record<string, unknown>} */ data) => {
    const response = await request.post(`/api/v1${path}`, {
      headers: {
        Accept: 'application/json',
        Origin: origin,
        Referer: `${origin}/`,
        'X-XSRF-TOKEN': decodeURIComponent(xsrf),
        'Idempotency-Key': randomUUID(),
      },
      data,
    });
    expect(response.status(), await response.text()).toBe(201);
    return (await response.json()).data;
  };
  const code = `E${tag}`
    .replace(/[^A-Za-z0-9]/g, '')
    .toUpperCase()
    .slice(0, 16);
  const department = await post('/departments', { code, name: `E2E ${tag}` });
  const position = await post('/positions', { code, title: 'E2E crew', department_id: department.id });
  const employee = await post('/employees', {
    first_name: 'Eve',
    surname: `Tester ${tag.toLowerCase().replace(/[^a-z]/g, '') || 'x'}`,
    sex: 'female',
    birthdate: '1995-01-15',
    civil_status: 'single',
    department_id: department.id,
    position_id: position.id,
    employment_status: 'regular',
    date_hired: '2026-01-05',
    payroll_group: 'SEMI_MONTHLY',
    basic_rate_centavos: 10_000,
    default_basic_hours_x100: 8_800,
  });
  return String(employee.id);
}

/**
 * A short username unique to this project and run.
 * @param {string} prefix
 * @param {import('@playwright/test').TestInfo} testInfo
 */
export function runUsername(prefix, testInfo) {
  return `e2e.${prefix}.${testInfo.project.name}.${Date.now().toString(36).slice(-5)}`.toLowerCase().slice(0, 32);
}

/**
 * First sign-in of a user made by createUser: forced change, MFA enrolment, privacy notice.
 * @param {import('@playwright/test').Page} page
 * @param {string} username
 * @param {string} oneTime
 * @param {string} password
 */
export async function firstSignIn(page, username, oneTime, password) {
  await signIn(page, username, oneTime);
  await changeForcedPassword(page, oneTime, password);
  await enrollMfa(page);
  await acknowledgePrivacyNotice(page);
}

/**
 * Confirms the step-up dialog if it appears, until `dialog` (the dialog that asked for the action) has closed.
 * @param {import('@playwright/test').Page} page
 * @param {string} password
 * @param {import('@playwright/test').Locator} dialog
 */
export async function reauthUntilClosed(page, password, dialog) {
  const stepUp = page.getByRole('dialog', { name: "Confirm it's you" });
  await expect
    .poll(async () => ((await stepUp.isVisible()) ? 'step-up' : (await dialog.count()) === 0 ? 'closed' : 'waiting'), {
      timeout: 15_000,
    })
    .not.toBe('waiting');
  if (await stepUp.isVisible()) {
    await stepUp.getByLabel('Password').fill(password);
    await stepUp.getByRole('button', { name: 'Confirm' }).click();
  }
  await expect(dialog).toHaveCount(0, { timeout: 15_000 });
}

/**
 * Spec 11: waits on My exports until the newest export is ready, downloads it and checks the file name.
 * @param {import('@playwright/test').Page} page
 * @param {RegExp} name
 */
export async function downloadLatestExport(page, name) {
  const main = page.locator('main#main');
  await expect
    .poll(
      async () => {
        await open(page, '/reports/exports');
        await expect(main.locator('app-data-table[aria-busy="true"], app-data-table [aria-busy="true"]')).toHaveCount(
          0,
        );
        return main.getByRole('button', { name: 'Download' }).count();
      },
      { timeout: 60_000, intervals: [1_000, 2_000, 5_000] },
    )
    .toBeGreaterThan(0);
  const download = page.waitForEvent('download', { timeout: 30_000 });
  await main.getByRole('button', { name: 'Download' }).first().click();
  expect((await download).suggestedFilename()).toMatch(name);
}
