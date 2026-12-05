// @ts-check
/**
 * Spec 06 settings, in every project, with the Super Admin's saved session (ADR 026). The idle
 * timeout goes to 10 and back to 30, because the shared session depends on it.
 */
import { expect, test } from '@playwright/test';
import { ROOT_STATE, expectPageBaseline, open, readRoot, reauthIfAsked } from './helpers.js';

test.use({ storageState: ROOT_STATE });

const SECURITY_FIELDS = [
  'Idle timeout (minutes)',
  'Cashier idle timeout (minutes)',
  'Maximum session length (hours)',
  'Failed sign-ins before lockout',
  'Minimum password length',
];

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} value
 */
async function saveIdle(page, value) {
  await page.getByRole('spinbutton', { name: 'Idle timeout (minutes)', exact: true }).fill(value);
  await page.getByRole('button', { name: 'Save security settings' }).click();
  await reauthIfAsked(page, readRoot().password, page.getByText('Security settings saved.').last());
}

test('every settings tab meets the baseline', async ({ page }) => {
  for (const group of ['regional', 'security', 'privacy', 'pos', 'payroll']) {
    await open(page, `/admin/settings/${group}`);
    await expect(page.locator('main#main h1')).toHaveText('Settings');
    await expect(page.locator('main#main form.settings-form').first()).toBeVisible();
    await expectPageBaseline(page);
  }
});

test('the admin sets the idle timeout to 10 and sees it after a reload', async ({ page }) => {
  test.setTimeout(60_000);
  await open(page, '/admin/settings/security');
  await saveIdle(page, '10');
  await page.reload();
  await expect(page.getByRole('spinbutton', { name: 'Idle timeout (minutes)', exact: true })).toHaveValue('10');
  await saveIdle(page, '30');
  await page.reload();
  await expect(page.getByRole('spinbutton', { name: 'Idle timeout (minutes)', exact: true })).toHaveValue('30');
});

test('a value out of range is refused next to its field', async ({ page }) => {
  await open(page, '/admin/settings/security');
  const field = page.getByRole('spinbutton', { name: 'Idle timeout (minutes)', exact: true });
  await field.fill('99');
  await page.getByRole('button', { name: 'Save security settings' }).click();
  await reauthIfAsked(page, readRoot().password, page.getByText('Must be between 5 and 30.').first());
  await expect(field).toHaveAttribute('aria-invalid', 'true');
});

test('keyboard: Tab reaches every security control and Save', async ({ page, browserName }) => {
  await open(page, '/admin/settings/security');
  await expect(page.getByRole('spinbutton', { name: SECURITY_FIELDS[0], exact: true })).toBeVisible();
  await page.evaluate(() => {
    /** @type {any} */ (window).__seen = new Set();
  });
  await page.locator('main#main h1').focus();
  // WebKit tabs only to text fields unless a macOS setting is on; Alt+Tab reaches every control.
  const tabKey = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  for (let i = 0; i < 40; i++) {
    await page.keyboard.press(tabKey);
    await page.evaluate(() => /** @type {any} */ (window).__seen.add(document.activeElement));
  }
  const targets = [
    ...SECURITY_FIELDS.map((label) => page.getByRole('spinbutton', { name: label, exact: true })),
    page.getByRole('button', { name: 'Save security settings' }),
  ];
  for (const target of targets) {
    expect(await target.evaluate((el) => /** @type {any} */ (window).__seen.has(el))).toBe(true);
  }
});
