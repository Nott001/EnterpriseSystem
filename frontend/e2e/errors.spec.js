// @ts-check
import { expect, test } from '@playwright/test';
import { ERROR_PAGES, ROOT_STATE, expectPageBaseline, open } from './helpers.js';

test.describe('error pages', () => {
  for (const { path, heading, action } of ERROR_PAGES) {
    test(`${path} explains the problem and offers "${action}"`, async ({ page }) => {
      await open(page, path);
      await expect(page.getByRole('heading', { level: 1 })).toHaveText(heading);
      await expect(page).toHaveTitle(`${heading} · OmniProduct`);
      await expect(page.locator('main p').first()).not.toBeEmpty();
      const primary = page.locator('main').getByRole(action === 'Go to home' ? 'link' : 'button', { name: action });
      await expect(primary).toBeVisible();
      await expectPageBaseline(page);
    });
  }

  test('shows the trace ID passed to the page', async ({ page }) => {
    await open(page, '/500?trace_id=01JDTRACE0000000000000000A');
    await expect(page.locator('main')).toContainText('01JDTRACE0000000000000000A');
  });

  test('ignores a trace ID that is not a plain identifier', async ({ page }) => {
    await open(page, '/500?trace_id=%3Cb%3Ex%3C%2Fb%3E');
    await expect(page.locator('main')).not.toContainText('<b>');
    await expect(page.locator('main b')).toHaveCount(0);
  });

  // Spec 06: home is the signed-in dashboard, so these two run with the Super Admin's session.
  test.describe('signed in', () => {
    test.use({ storageState: ROOT_STATE });

    test('an unknown path shows "Page not found"', async ({ page }) => {
      await open(page, '/nope');
      await expect(page.getByRole('heading', { level: 1 })).toHaveText('Page not found');
      await page.locator('main').getByRole('link', { name: 'Go to home' }).click();
      await expect(page).toHaveURL(/\/$/);
      await expect(page.getByRole('heading', { level: 1 })).toHaveText('Dashboard');
      // In-app navigation moves focus to the new page's heading.
      await expect(page.getByRole('heading', { level: 1 })).toBeFocused();
    });

    test('"Try again" on an error route goes back to the previous page', async ({ page }) => {
      await open(page, '/');
      await page.evaluate(() => {
        history.pushState(null, '', '/429');
        dispatchEvent(new PopStateEvent('popstate'));
      });
      await expect(page.getByRole('heading', { level: 1 })).toHaveText('Too many requests');
      await page.getByRole('button', { name: 'Try again' }).click();
      await expect(page.getByRole('heading', { level: 1 })).toHaveText('Dashboard');
    });
  });
});
