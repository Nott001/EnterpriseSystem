// @ts-check
import { defineConfig, devices } from '@playwright/test';

// ADR 011: six viewports in Chromium, iPhone/iPad proxies in WebKit, desktop Firefox.
// Phone and tablet sizes run with touch emulation (isMobile for phones where the engine supports it).
const desktopChrome = devices['Desktop Chrome'];
const desktopSafari = devices['Desktop Safari'];
const desktopFirefox = devices['Desktop Firefox'];

/**
 * @param {string} name
 * @param {object} base
 * @param {{ width: number, height: number }} viewport
 * @param {{ isMobile?: boolean, hasTouch?: boolean }} [extra]
 */
function project(name, base, viewport, extra = {}) {
  // Spec 05: every project waits for the first Super Admin's onboarding (identity.setup.js).
  return { name, use: { ...base, viewport, ...extra }, dependencies: ['identity-setup'], testIgnore: /\.setup\.js$/ };
}

export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  forbidOnly: Boolean(process.env.CI),
  retries: 0,
  // One browser at a time by default: concurrent WebKit/Firefox instances starve a default
  // Docker Desktop VM and runs stall. CI runners can raise it with E2E_WORKERS.
  workers: Number(process.env.E2E_WORKERS ?? 1),
  timeout: 30_000,
  expect: { timeout: 5_000 },
  reporter: [['list'], ['html', { outputFolder: 'playwright-report', open: 'never' }]],
  outputDir: 'test-results',
  use: {
    baseURL: process.env.E2E_BASE_URL ?? 'https://localhost',
    ignoreHTTPSErrors: true,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },
  projects: [
    {
      name: 'identity-setup',
      testMatch: /identity\.setup\.js$/,
      use: { ...desktopChrome, viewport: { width: 1366, height: 768 } },
    },
    project('chromium-320', desktopChrome, { width: 320, height: 568 }),
    project('chromium-390', desktopChrome, { width: 390, height: 844 }, { isMobile: true, hasTouch: true }),
    project('chromium-768', desktopChrome, { width: 768, height: 1024 }, { hasTouch: true }),
    project('chromium-1024', desktopChrome, { width: 1024, height: 768 }, { hasTouch: true }),
    project('chromium-1366', desktopChrome, { width: 1366, height: 768 }, { hasTouch: true }),
    project('chromium-1920', desktopChrome, { width: 1920, height: 1080 }),
    project('webkit-390', desktopSafari, { width: 390, height: 844 }, { isMobile: true, hasTouch: true }),
    project('webkit-1024', desktopSafari, { width: 1024, height: 768 }, { hasTouch: true }),
    project('firefox-1920', desktopFirefox, { width: 1920, height: 1080 }),
  ],
});
