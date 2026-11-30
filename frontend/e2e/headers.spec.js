// @ts-check
import { expect, test } from '@playwright/test';
import { ERROR_PAGES, open } from './helpers.js';

const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://";

/**
 * Collects CSP and Trusted Types violations: `securitypolicyviolation` events (recorded by an
 * init script that runs before any page script) plus matching console messages and page errors.
 * @param {import('@playwright/test').Page} page
 */
async function watchViolations(page) {
  /** @type {string[]} */
  const problems = [];
  const pattern = /content security policy|content-security-policy|trusted ?type|trustedhtml|trustedscript|csp/i;
  page.on('console', (message) => {
    if (pattern.test(message.text())) problems.push(`console ${message.type()}: ${message.text()}`);
  });
  page.on('pageerror', (error) => {
    if (pattern.test(String(error))) problems.push(`page error: ${error}`);
  });
  await page.addInitScript(() => {
    /** @type {any} */ (window).__violations = [];
    document.addEventListener('securitypolicyviolation', (event) => {
      /** @type {any} */ (window).__violations.push(`${event.violatedDirective} blocked ${event.blockedURI}`);
    });
  });
  return async () => {
    const fromEvents = await page.evaluate(() => /** @type {any} */ (window).__violations ?? []);
    return [...problems, ...fromEvents];
  };
}

test.describe('security headers and CSP', () => {
  test('the SPA response carries the security headers', async ({ page }) => {
    const response = await page.goto('/');
    expect(response).not.toBeNull();
    const headers = response?.headers() ?? {};
    expect(headers['content-security-policy']).toContain(CSP);
    expect(headers['content-security-policy']).toContain("object-src 'none'");
    expect(headers['content-security-policy']).toContain("base-uri 'none'");
    expect(headers['content-security-policy']).toContain("frame-ancestors 'none'");
    expect(headers['content-security-policy']).toContain("form-action 'self'");
    expect(headers['content-security-policy']).toContain("require-trusted-types-for 'script'");
    expect(headers['strict-transport-security']).toBe('max-age=31536000; includeSubDomains');
    expect(headers['x-content-type-options']).toBe('nosniff');
    expect(headers['referrer-policy']).toBe('strict-origin-when-cross-origin');
    expect(headers['permissions-policy']).toBe('camera=(), microphone=(), geolocation=()');
    expect(headers['cross-origin-opener-policy']).toBe('same-origin');
  });

  const paths = ['/', ...ERROR_PAGES.map((p) => p.path), '/nope'];
  for (const path of paths) {
    test(`no CSP or Trusted Types violations on ${path}`, async ({ page }) => {
      const violations = await watchViolations(page);
      await open(page, path);
      expect(await violations()).toEqual([]);
    });
  }

  test('no CSP or Trusted Types violations while using the gallery', async ({ page }) => {
    const violations = await watchViolations(page);
    await open(page, '/_gallery');
    await page.getByRole('button', { name: 'Show long toast' }).click();
    await expect(page.locator('.toast').first()).toBeVisible();
    await page.getByRole('button', { name: 'Open modal' }).click();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Delete sample record' }).click();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Show loading state' }).click();
    await page.getByRole('button', { name: 'Show loaded state' }).click();
    await page.locator('#gallery-payroll').getByRole('button', { name: 'Next page' }).click();
    // Client-side navigation renders a new page through the router.
    await page.evaluate(() => {
      history.pushState(null, '', '/404');
      dispatchEvent(new PopStateEvent('popstate'));
    });
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Page not found');
    expect(await violations()).toEqual([]);
  });
});
