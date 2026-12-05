// @ts-check
/**
 * Spec 06 acceptance criterion 1 and the privacy gate (ADR 026 item 9), in every project. The
 * setup published notice v1; an HR user made here must acknowledge it at first sign-in, then
 * sees the dashboard with the Security widget only, no Settings or Audit log in the navigation,
 * and the 403 page at /admin/settings/regional.
 */
import { expect, test } from '@playwright/test';
import { ROOT_STATE, createUser, expectPageBaseline, firstSignIn, open, runUsername } from './helpers.js';

const HR_PASSWORD = 'willow harbor beneath autumn stars';

test('a new HR user acknowledges the notice and sees only what HR may see', async ({ page, playwright }, testInfo) => {
  test.setTimeout(180_000);
  const root = await playwright.request.newContext({
    baseURL: testInfo.project.use.baseURL,
    ignoreHTTPSErrors: true,
    storageState: ROOT_STATE,
  });
  const username = runUsername('hr', testInfo);
  const oneTime = await createUser(root, { username, displayName: 'E2E HR Reader', roles: ['HR'] });
  await root.dispose();

  await firstSignIn(page, username, oneTime, HR_PASSWORD);

  const main = page.locator('main#main');
  await expect(main.locator('h1')).toHaveText('Dashboard');
  await expect(main.getByRole('heading', { level: 2, name: 'Security' })).toBeVisible();
  await expect(main.getByRole('heading', { level: 2, name: 'System' })).toHaveCount(0);
  await expectPageBaseline(page);

  await expect(page.locator('a[href^="/admin/settings"]')).toHaveCount(0);
  await expect(page.locator('a[href="/admin/audit"]')).toHaveCount(0);

  // The acknowledgment holds across a reload: no modal the second time.
  await open(page, '/account');
  await expect(page.getByRole('dialog', { name: 'Privacy notice' })).toHaveCount(0);

  await page.goto('/admin/settings/regional');
  await expect(main.locator('h1')).toHaveText("You don't have access to this page");
});
