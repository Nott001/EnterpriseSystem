// @ts-check
import { expect, test } from '@playwright/test';
import { ROOT_STATE, expectPageBaseline, open, viewportWidth } from './helpers.js';

test('signed out, home sends the visitor to sign in', async ({ page }) => {
  await page.goto('/');
  await expect(page).toHaveURL(/\/login/);
  await expect(page.locator('main#main h1')).toBeVisible();
});

test.describe('app shell', () => {
  // Spec 06: `/` is the signed-in dashboard, so the shell is checked with the Super Admin's session.
  test.use({ storageState: ROOT_STATE });

  test('home is the dashboard and meets the baseline (axe, 44px targets, no horizontal overflow)', async ({ page }) => {
    await open(page, '/');
    await expect(page.locator('main#main h1')).toHaveText('Dashboard');
    await expect(page).toHaveTitle('Dashboard · OmniProduct');
    await expectPageBaseline(page);
  });

  test('has header, primary navigation and main landmarks', async ({ page }) => {
    await open(page, '/');
    await expect(page.getByRole('banner')).toBeVisible();
    await expect(page.getByRole('main')).toBeVisible();
    // The phone nav lives in the drawer; from 720px it is the rail or sidebar.
    if (viewportWidth(page) >= 720) {
      await expect(page.getByRole('navigation', { name: 'Primary' })).toBeVisible();
    }
  });

  test('keyboard: the first Tab reaches the skip link, which moves focus to main', async ({ page }) => {
    await open(page, '/');
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to main content' });
    await expect(skip).toBeFocused();
    await expect(skip).toBeInViewport();
    await page.keyboard.press('Enter');
    await expect(page.locator('main#main')).toBeFocused();
  });

  test('phone: the menu button opens a focus-trapped drawer that Esc closes', async ({ page }) => {
    test.skip(viewportWidth(page) >= 720, 'drawer is the phone layout');
    await open(page, '/');
    const menu = page.getByRole('button', { name: 'Open menu' });
    await expect(menu).toHaveAttribute('aria-expanded', 'false');
    await menu.focus();
    await page.keyboard.press('Enter');
    const drawer = page.locator('dialog.app__drawer');
    await expect(drawer).toBeVisible();
    await expect(menu).toHaveAttribute('aria-expanded', 'true');
    for (let i = 0; i < 8; i++) {
      await page.keyboard.press('Tab');
      expect(await drawer.evaluate((d) => d.contains(document.activeElement))).toBe(true);
    }
    for (let i = 0; i < 3; i++) {
      await page.keyboard.press('Shift+Tab');
      expect(await drawer.evaluate((d) => d.contains(document.activeElement))).toBe(true);
    }
    await expectPageBaseline(page);
    await page.keyboard.press('Escape');
    await expect(drawer).toBeHidden();
    await expect(menu).toBeFocused();
    await expect(menu).toHaveAttribute('aria-expanded', 'false');
  });

  test('phone: tapping the scrim closes the drawer', async ({ page }) => {
    test.skip(viewportWidth(page) >= 720, 'drawer is the phone layout');
    await open(page, '/');
    await page.getByRole('button', { name: 'Open menu' }).click();
    const drawer = page.locator('dialog.app__drawer');
    await expect(drawer).toBeVisible();
    const size = page.viewportSize() ?? { width: 320, height: 568 };
    await page.mouse.click(size.width - 5, size.height / 2);
    await expect(drawer).toBeHidden();
  });

  test('tablet: a 64px icon rail', async ({ page }) => {
    const width = viewportWidth(page);
    test.skip(width < 720 || width >= 1280, 'rail is the 720–1279px layout');
    await open(page, '/');
    await expect(page.getByRole('button', { name: 'Open menu' })).toBeHidden();
    const box = await page.locator('.app__side').boundingBox();
    expect(Math.round(box?.width ?? 0)).toBe(64);
  });

  test('desktop: the full 248px sidebar and 68px top bar', async ({ page }) => {
    test.skip(viewportWidth(page) < 1280, 'sidebar is the 1280px+ layout');
    await open(page, '/');
    await expect(page.locator('.app__side')).toBeVisible();
    await expect(page.locator('.app > .app__brand .app__brand-text')).toBeVisible();
    const side = await page.locator('.app__side').boundingBox();
    expect(Math.round(side?.width ?? 0)).toBe(248);
    const top = await page.locator('.app__top').boundingBox();
    expect(Math.round(top?.height ?? 0)).toBe(68);
  });

  test('the theme toggle switches data-theme and persists after reload', async ({ page }) => {
    await open(page, '/');
    const html = page.locator('html');
    const phone = viewportWidth(page) < 720;
    const group = () =>
      phone
        ? page.locator('dialog.app__drawer').getByRole('group', { name: 'Color theme' })
        : page.locator('.app__top').getByRole('group', { name: 'Color theme' });
    if (phone) await page.getByRole('button', { name: 'Open menu' }).click();
    await group().getByRole('button', { name: 'Dark' }).click();
    await expect(html).toHaveAttribute('data-theme', 'dark');
    await expect(group().getByRole('button', { name: 'Dark' })).toHaveAttribute('aria-pressed', 'true');
    expect(await page.evaluate(() => localStorage.getItem('theme'))).toBe('dark');
    await expectPageBaseline(page);

    await page.reload();
    await expect(page.locator('main#main h1')).toBeVisible();
    await expect(html).toHaveAttribute('data-theme', 'dark');
    if (phone) await page.getByRole('button', { name: 'Open menu' }).click();
    await expect(group().getByRole('button', { name: 'Dark' })).toHaveAttribute('aria-pressed', 'true');

    await group().getByRole('button', { name: 'Light' }).click();
    await expect(html).toHaveAttribute('data-theme', 'light');
  });

  test('System follows the OS colour scheme', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    await open(page, '/');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await page.emulateMedia({ colorScheme: 'light' });
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
  });
});
