// @ts-check
/**
 * Spec 06 admin shell, in every project, with the Super Admin's saved session: the dashboard and
 * its widgets, grouped navigation, the environment badge, the session timer and the user menu.
 * Nothing here signs out: the session is shared with other specs.
 */
import { expect, test } from '@playwright/test';
import { ROOT_STATE, expectPageBaseline, open, viewportWidth } from './helpers.js';

test.use({ storageState: ROOT_STATE });

test('the dashboard shows the Security and System widgets to the Super Admin', async ({ page }) => {
  await open(page, '/');
  const main = page.locator('main#main');
  await expect(main.locator('h1')).toHaveText('Dashboard');
  await expect(main.getByRole('heading', { level: 2, name: 'Security' })).toBeVisible();
  await expect(main.getByRole('heading', { level: 2, name: 'System' })).toBeVisible();
  await expect(main.getByRole('link', { name: 'Open audit log' })).toBeVisible();
  await expectPageBaseline(page);
});

test('navigation groups the administration pages', async ({ page }) => {
  await open(page, '/');
  const phone = viewportWidth(page) < 720;
  if (phone) await page.getByRole('button', { name: 'Open menu' }).click();
  const nav = phone ? page.locator('dialog.app__drawer nav') : page.locator('.app__side');
  const admin = nav.getByRole('list', { name: 'Administration' });
  for (const name of ['Users', 'Settings', 'Audit log']) {
    await expect(admin.getByRole('link', { name })).toBeVisible();
  }
  await expect(nav.getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');
  await expectPageBaseline(page);
});

test('the environment badge matches the server and the timer counts down from 720px', async ({ page }) => {
  await open(page, '/');
  const environment = await page.evaluate(async () => {
    const response = await fetch('/api/v1/auth/me', { headers: { Accept: 'application/json' } });
    const body = await response.json();
    return String((body.data ?? body).environment);
  });
  expect(environment).toMatch(/^[A-Z]+$/);
  await expect(page.locator('[data-env]')).toContainText(environment);
  const timer = page.getByRole('timer');
  if (viewportWidth(page) >= 720) {
    await expect(timer).toBeVisible();
    await expect(timer).toContainText(/\d+:\d\d/);
  } else {
    await expect(timer).toBeHidden();
  }
});

test('keyboard: the user menu opens on Enter, arrows move, Esc returns focus', async ({ page }) => {
  await open(page, '/');
  const button = page.getByRole('button', { name: 'E2E Root', exact: true });
  await button.focus();
  await page.keyboard.press('Enter');
  const menu = page.getByRole('menu', { name: 'Account' });
  await expect(menu).toBeVisible();
  await expect(menu.getByRole('menuitem', { name: 'My account' })).toBeFocused();
  await page.keyboard.press('ArrowDown');
  await expect(menu.getByRole('menuitem', { name: 'Sign out' })).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(menu).toBeHidden();
  await expect(button).toBeFocused();

  // The open menu meets the baseline too.
  await button.click();
  await expect(menu).toBeVisible();
  await expectPageBaseline(page);
});
