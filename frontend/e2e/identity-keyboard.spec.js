// @ts-check
/**
 * Spec 05 accessibility review: the sign-in form works with the keyboard alone (WCAG 2.1.1), in a
 * sensible order (2.4.3), and a failed attempt is announced with focus back on the username (3.3.1).
 */
import { expect, test } from '@playwright/test';
import { open } from './helpers.js';

test('signs in by keyboard alone and announces a failed attempt', async ({ page, browserName }, testInfo) => {
  // WebKit only tabs to form fields unless "Press Tab to highlight each item" is on (a macOS setting).
  const tabKey = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  await open(page, '/login');
  const username = page.getByLabel('Username');
  await username.focus();
  // One username per project: the login limit allows 5 attempts per username and address a minute.
  await page.keyboard.type(`nobody.${testInfo.project.name}`);
  await page.keyboard.press(tabKey);
  await expect(page.getByLabel('Password', { exact: true })).toBeFocused();
  await page.keyboard.type('not the password at all');
  await page.keyboard.press('Enter');

  await expect(page.getByRole('alert')).toContainText('Invalid username or password.');
  await expect(username).toBeFocused();
  await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
});
