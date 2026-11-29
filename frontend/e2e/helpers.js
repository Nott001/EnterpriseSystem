// @ts-check
/**
 * Shared e2e checks (ADR 008, ADR 011). Every UI page runs these in every Playwright project.
 */
import { expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

export const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/** Paths of the pages this spec ships (the gallery only exists in gallery builds). */
export const ERROR_PAGES = [
  { path: '/401', heading: 'Please sign in', action: 'Go to home' },
  { path: '/403', heading: "You don't have access to this page", action: 'Go to home' },
  { path: '/404', heading: 'Page not found', action: 'Go to home' },
  { path: '/419', heading: 'Your session expired', action: 'Try again' },
  { path: '/429', heading: 'Too many requests', action: 'Try again' },
  { path: '/500', heading: 'Something went wrong', action: 'Try again' },
];

/**
 * Loads a page and waits until the router has rendered its h1.
 * @param {import('@playwright/test').Page} page
 * @param {string} path
 */
export async function open(page, path) {
  await page.goto(path);
  await expect(page.locator('main#main h1')).toBeVisible();
}

/**
 * axe-core with the WCAG 2.0–2.2 A/AA tags: zero violations.
 * @param {import('@playwright/test').Page} page
 */
export async function expectNoA11yViolations(page) {
  const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze();
  const violations = results.violations.map((v) => ({
    id: v.id,
    help: v.help,
    targets: v.nodes.map((n) => n.target.join(' ')),
  }));
  expect(violations).toEqual([]);
}

/**
 * Every visible interactive element is at least 44×44 CSS px (WCAG 2.5.8, ADR 008).
 * Exceptions: inline text links (no class) whose nearest block ancestor is a `p` or `li` of
 * running text; tab panels, which take `tabindex="0"` for keyboard reading only (WAI-ARIA tabs
 * pattern) and are not pointer targets. Checkboxes and radios are measured by their label row, because clicking the
 * label activates the control (the label is part of the target).
 * @param {import('@playwright/test').Page} page
 */
export async function expectTargetsAtLeast44(page) {
  const offenders = await page.evaluate(() => {
    const selector = 'a, button, input, select, textarea, [role=button], [role=tab], [tabindex="0"]';
    const blockDisplays = new Set(['block', 'flex', 'grid', 'list-item', 'table', 'table-cell', 'flow-root']);
    /** @param {Element} el */
    const describe = (el) => {
      const id = el.id ? `#${el.id}` : '';
      const cls = el.getAttribute('class') ? `.${el.getAttribute('class')?.trim().split(/\s+/).join('.')}` : '';
      const name = (el.getAttribute('aria-label') ?? el.textContent ?? '').trim().slice(0, 40);
      return `${el.tagName.toLowerCase()}${id}${cls} "${name}"`;
    };
    /** @param {Element} el */
    const isInlineTextLink = (el) => {
      if (el.tagName !== 'A' || el.hasAttribute('class')) return false;
      let parent = el.parentElement;
      while (parent && !blockDisplays.has(getComputedStyle(parent).display)) parent = parent.parentElement;
      return Boolean(parent && (parent.tagName === 'P' || parent.tagName === 'LI'));
    };
    /** @type {string[]} */
    const out = [];
    for (const el of Array.from(document.querySelectorAll(selector))) {
      if (!el.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true })) continue;
      if (el.closest('.visually-hidden, [inert]')) continue;
      if (isInlineTextLink(el)) continue;
      if (el.getAttribute('role') === 'tabpanel') continue;
      /** @type {Element} */
      let target = el;
      if (el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio')) {
        target = el.labels?.[0] ?? el.closest('label') ?? el;
      }
      const box = target.getBoundingClientRect();
      if (box.width < 44 - 0.5 || box.height < 44 - 0.5) {
        out.push(`${describe(el)} is ${Math.round(box.width)}x${Math.round(box.height)}`);
      }
    }
    return out;
  });
  expect(offenders).toEqual([]);
}

/**
 * The page itself never scrolls sideways (only labelled table regions may).
 * @param {import('@playwright/test').Page} page
 */
export async function expectNoHorizontalOverflow(page) {
  const { scrollWidth, innerWidth } = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
  expect(scrollWidth, 'page scrolls horizontally').toBeLessThanOrEqual(innerWidth);
}

/**
 * Runs the three per-page checks.
 * @param {import('@playwright/test').Page} page
 */
export async function expectPageBaseline(page) {
  await expectNoHorizontalOverflow(page);
  await expectTargetsAtLeast44(page);
  await expectNoA11yViolations(page);
}

/**
 * @param {import('@playwright/test').Page} page
 */
export function viewportWidth(page) {
  return page.viewportSize()?.width ?? 0;
}
