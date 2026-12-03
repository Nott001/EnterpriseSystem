// @ts-check
/**
 * Spec 05 identity scenario, in every project (ADR 011). The Super Admin onboarded by
 * identity.setup.js creates an HR user for this project; the HR user signs in with the one-time
 * password, changes it, enrols MFA, and sees My Account but not user administration.
 */
import { expect, test } from '@playwright/test';
import {
  changeForcedPassword,
  enrollMfa,
  expectPageBaseline,
  freshTotp,
  open,
  readRoot,
  acknowledgePrivacyNotice,
  signIn,
  signOut,
} from './helpers.js';

const HR_PASSWORD = 'copper meadow under evening rain';

test('a Super Admin creates an HR user who completes first sign-in and sees only their own pages', async ({
  page,
}, testInfo) => {
  test.setTimeout(180_000);
  const root = readRoot();
  if (!root.secret) throw new Error('identity.setup.js did not run');
  // A run suffix lets the scenario rerun without resetting erp_dev.
  const hrUsername = `e2e.hr.${testInfo.project.name}.${Date.now().toString(36).slice(-5)}`.toLowerCase().slice(0, 32);

  // 1. The Super Admin signs in with password and TOTP.
  await signIn(page, root.username, root.password);
  await expect(page).toHaveURL(/\/login\/mfa/);
  await expectPageBaseline(page);
  await page.getByLabel('Authentication code').fill(await freshTotp(root.secret));
  await page.getByRole('button', { name: 'Verify', exact: true }).click();
  await expect(page.locator('main#main h1')).toHaveText('Dashboard');
  await expect(page.locator('a[href="/admin/users"]')).not.toHaveCount(0);
  await expect(page.locator('a[href="/account"]')).not.toHaveCount(0);

  // 2. Users list and create form.
  await open(page, '/admin/users');
  await expectPageBaseline(page);
  await open(page, '/admin/users/new');
  await expectPageBaseline(page);
  await page.getByLabel('Username').fill(hrUsername);
  await page.getByLabel('Display name').fill('E2E HR Officer');
  await page.getByRole('checkbox', { name: /HR Officer/ }).check();
  // HR is not privileged: no reason is asked for. (The employee link's own reason field is hidden too, until an
  // employee is chosen; this checks the role-change reason.)
  await expect(page.locator('textarea[name="reason"]')).toBeHidden();
  await page.getByLabel('Show a one-time password').check();
  await page.getByRole('button', { name: 'Create user' }).click();

  const dialog = page.getByRole('dialog', { name: 'One-time password' });
  await expect(dialog).toBeVisible();
  const oneTime = ((await dialog.locator('li.num').first().textContent()) ?? '').trim();
  expect(oneTime.length).toBeGreaterThanOrEqual(12);
  await dialog.getByRole('button', { name: 'Done' }).click();
  await expect(page).toHaveURL(/\/admin\/users\/[0-9A-Z]{26}$/);
  await expectPageBaseline(page);

  // 3. My Account for the Super Admin.
  await open(page, '/account');
  await expectPageBaseline(page);

  // 4. Sign out through the user menu.
  await signOut(page, 'E2E Root');

  // 5. The HR user's first sign-in: forced change, then MFA enrolment (HR requires MFA).
  await signIn(page, hrUsername, oneTime);
  await changeForcedPassword(page, oneTime, HR_PASSWORD);
  await enrollMfa(page);
  // Spec 06: notice v1 (published by the setup) is acknowledged before anything else.
  await acknowledgePrivacyNotice(page);
  await expect(page.locator('main#main h1')).toHaveText('Dashboard');

  // 6. My Account only; user administration is refused.
  await expect(page.locator('a[href="/account"]')).not.toHaveCount(0);
  await expect(page.locator('a[href="/admin/users"]')).toHaveCount(0);
  await open(page, '/account');
  await expectPageBaseline(page);
  await page.goto('/admin/users');
  await expect(page.locator('main#main h1')).toHaveText("You don't have access to this page");
});
