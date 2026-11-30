// @ts-check
import { expect, test } from '@playwright/test';
import {
  expectNoA11yViolations,
  expectNoHorizontalOverflow,
  expectPageBaseline,
  open,
  viewportWidth,
} from './helpers.js';

// The gallery's 60-character unbroken name (Review Focus 5).
const LONG_NAME = 'Maximilianoalexandersantiagodelacruzbuenaventuramagsaysayjrx';

/**
 * The element's box lies inside the viewport horizontally.
 * @param {import('@playwright/test').Page} page
 * @param {import('@playwright/test').Locator} locator
 */
async function expectWithinViewportWidth(page, locator) {
  const box = await locator.boundingBox();
  const width = viewportWidth(page);
  expect(box, 'element has a box').not.toBeNull();
  expect(Math.floor(box?.x ?? -1)).toBeGreaterThanOrEqual(0);
  expect(Math.ceil((box?.x ?? 0) + (box?.width ?? 0))).toBeLessThanOrEqual(width);
}

test.describe('component gallery', () => {
  test.beforeEach(async ({ page }) => {
    await open(page, '/_gallery');
    await expect(page.locator('h1')).toHaveText('Component gallery');
  });

  test('meets the baseline (axe, 44px targets, no horizontal overflow)', async ({ page }) => {
    expect(LONG_NAME).toHaveLength(60);
    await expectPageBaseline(page);
  });

  test('keyboard focus shows a solid 2px outline in both themes (ADR 008, WCAG 1.4.11)', async ({ page }) => {
    for (const theme of ['light', 'dark']) {
      await page.evaluate((t) => document.documentElement.setAttribute('data-theme', t), theme);
      for (const target of [page.locator('main button').first(), page.locator('main input').first()]) {
        await target.focus();
        const style = await target.evaluate((el) => {
          const s = getComputedStyle(el);
          return { style: s.outlineStyle, width: s.outlineWidth, color: s.outlineColor };
        });
        expect(style.style, `${theme} outline style`).toBe('solid');
        expect(style.width, `${theme} outline width`).toBe('2px');
        expect(style.color, `${theme} outline colour`).toBe(
          theme === 'light' ? 'rgb(34, 97, 250)' : 'rgb(126, 164, 255)',
        );
      }
    }
  });

  test('record lists are cards on phones and a table from 720px', async ({ page }) => {
    const employees = page.locator('app-data-table#gallery-employees');
    const cards = employees.locator('.record-list');
    const region = employees.getByRole('region', { name: 'Employees' });
    if (viewportWidth(page) < 720) {
      await expect(cards).toBeVisible();
      await expect(region).toBeHidden();
      await expect(cards.locator('a.record-card').first()).toHaveAttribute('href', /^\/employees\//);
    } else {
      await expect(region).toBeVisible();
      await expect(cards).toBeHidden();
      await expect(employees.locator('table')).toHaveClass(/table--pinned-last/);
    }
  });

  test('Review Focus 5: the 60-character name wraps in a card, a form error, a toast and a modal', async ({ page }) => {
    // Card (phones) or table cell inside its scroll region (720px+).
    if (viewportWidth(page) < 720) {
      const title = page.locator('#gallery-employees .record-card__title', { hasText: LONG_NAME });
      await expect(title).toBeVisible();
      await expect(title).toHaveText(LONG_NAME);
      await expectWithinViewportWidth(page, title);
    }
    const fieldError = page.locator('.field__error', { hasText: LONG_NAME });
    await expect(fieldError).toBeVisible();
    await expectWithinViewportWidth(page, fieldError);
    await expectNoHorizontalOverflow(page);

    await page.getByRole('button', { name: 'Show long toast' }).click();
    const toast = page.locator('.toast', { hasText: LONG_NAME });
    await expect(toast).toBeVisible();
    await expectWithinViewportWidth(page, toast);
    await expectNoHorizontalOverflow(page);
    await toast.getByRole('button', { name: 'Dismiss' }).click();
    await expect(toast).toHaveCount(0);

    const opener = page.getByRole('button', { name: 'Open modal' });
    await opener.click();
    const dialog = page.getByRole('dialog', { name: LONG_NAME });
    await expect(dialog).toBeVisible();
    await expectWithinViewportWidth(page, dialog.locator('.modal__title'));
    await expectNoHorizontalOverflow(page);
    await expectNoA11yViolations(page);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();
  });

  test('saving from the modal closes it and confirms with a visible toast', async ({ page }) => {
    const opener = page.getByRole('button', { name: 'Open modal' });
    await opener.click();
    const dialog = page.getByRole('dialog', { name: LONG_NAME });
    await dialog.getByRole('button', { name: 'Save changes' }).click();
    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();
    const toast = page.locator('.toast', { hasText: 'Changes saved' });
    await expect(toast).toBeVisible();
    const onTop = await toast.evaluate((el) => {
      const box = el.getBoundingClientRect();
      const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
      return Boolean(hit && el.contains(hit));
    });
    expect(onTop).toBe(true);
  });

  test('confirm resolves from the keyboard', async ({ page }) => {
    await page.getByRole('button', { name: 'Delete sample record' }).click();
    const dialog = page.getByRole('dialog', { name: 'Delete this record?' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('.toast', { hasText: 'Kept the record' })).toBeVisible();
  });

  test('table sorting and paging work from the keyboard', async ({ page }) => {
    const employees = page.locator('app-data-table#gallery-employees');
    test.skip(viewportWidth(page) < 720, 'sorting controls are part of the table layout');
    const nameHeader = employees.locator('thead th').first();
    await nameHeader.getByRole('button').focus();
    await page.keyboard.press('Enter');
    await expect(nameHeader).toHaveAttribute('aria-sort', 'ascending');
    await expect(employees.locator('thead th').first().getByRole('button')).toBeFocused();
    await expect(employees.locator('tbody tr').first()).toContainText('Ana Reyes');
    await page.keyboard.press('Enter');
    await expect(nameHeader).toHaveAttribute('aria-sort', 'descending');

    await employees.getByRole('button', { name: 'Next page' }).click();
    await expect(employees.getByRole('button', { name: 'Page 2' })).toHaveAttribute('aria-current', 'page');
    await expect(employees.locator('tbody tr')).toHaveCount(10);
  });

  test('the dense grid scrolls inside its region with the arrow keys', async ({ page }) => {
    const region = page.locator('#gallery-payroll').getByRole('region', { name: 'Payroll entries' });
    await expect(region).toBeVisible();
    const sizes = await region.evaluate((el) => ({ scroll: el.scrollWidth, client: el.clientWidth }));
    expect(sizes.scroll).toBeGreaterThan(sizes.client);
    await region.focus();
    await expect(region).toBeFocused();
    for (let i = 0; i < 6; i++) await page.keyboard.press('ArrowRight');
    await expect.poll(() => region.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
    await expect(page.locator('#gallery-payroll tfoot')).toContainText('Total');
    await expectNoHorizontalOverflow(page);
  });

  test('loading and empty states', async ({ page }) => {
    await expect(page.locator('#gallery-empty .empty')).toContainText('No records yet');
    await page.getByRole('button', { name: 'Show loading state' }).click();
    const employees = page.locator('app-data-table#gallery-employees');
    await expect(employees).toHaveAttribute('aria-busy', 'true');
    await expect(employees.locator('.skeleton').filter({ visible: true }).first()).toBeVisible();
    await page.getByRole('button', { name: 'Show loaded state' }).click();
    await expect(employees).not.toHaveAttribute('aria-busy', 'true');
  });

  test('tabs work with the arrow keys', async ({ page }) => {
    const tabs = page.locator('app-tabs').getByRole('tab');
    await tabs.first().focus();
    await page.keyboard.press('ArrowRight');
    await expect(tabs.nth(1)).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
  });
});
