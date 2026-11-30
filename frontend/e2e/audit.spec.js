// @ts-check
/**
 * Spec 06 audit viewer, in every project. An Auditor made here (after the notice) opens Settings
 * read-only, then the audit log: filters by settings.updated, opens the before/after drawer, and
 * verifies the chain. Keyboard only for the filters and the drawer (acceptance criterion 8).
 */
import { expect, test } from '@playwright/test';
import {
  ROOT_STATE,
  createUser,
  expectPageBaseline,
  firstSignIn,
  open,
  reauthIfAsked,
  runUsername,
} from './helpers.js';

const AUDITOR_PASSWORD = 'granite river past silver dunes';

test('an Auditor reads settings, filters the audit log, opens an entry and verifies the chain', async ({
  page,
  playwright,
  browserName,
}, testInfo) => {
  test.setTimeout(240_000);
  const root = await playwright.request.newContext({
    baseURL: testInfo.project.use.baseURL,
    ignoreHTTPSErrors: true,
    storageState: ROOT_STATE,
  });
  const username = runUsername('aud', testInfo);
  const oneTime = await createUser(root, { username, displayName: 'E2E Auditor', roles: ['AUDITOR'] });
  await root.dispose();
  await firstSignIn(page, username, oneTime, AUDITOR_PASSWORD);

  // 1. Settings, read-only.
  await open(page, '/admin/settings/company');
  const main = page.locator('main#main');
  const legal = main.getByRole('textbox', { name: /^Legal name/ });
  // View-only fields are readonly: readable at full contrast and reachable by Tab, but not editable.
  await expect(legal).not.toBeEditable();
  await expect(legal).toBeEnabled();
  await expect(main.getByRole('button', { name: /^Save / })).toHaveCount(0);
  await expectPageBaseline(page);

  // 2. The audit log, filtered with the keyboard only.
  await open(page, '/admin/audit');
  await expect(main.locator('h1')).toHaveText('Audit log');
  await expectPageBaseline(page);
  const form = main.locator('form[data-audit-filters]');
  // Record document.activeElement after each key press: WebKit fires focusin on a date input's inner parts.
  const seen = await page.evaluateHandle(() => new Set());
  await main.locator('h1').focus();
  // WebKit tabs only to text fields unless a macOS setting is on; Alt+Tab reaches every control.
  const tabKey = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  for (let i = 0; i < 30; i++) {
    await page.keyboard.press(tabKey);
    await seen.evaluate((set) => set.add(document.activeElement));
  }
  for (const name of ['from', 'to', 'actor', 'outcome', 'module', 'action', 'subject_type', 'subject_id', 'ip']) {
    const control = form.locator(`[name="${name}"]`);
    expect(await control.evaluate((el, s) => s.has(el), seen), `Tab reaches ${name}`).toBe(true);
  }

  await form.locator('[name="module"]').focus();
  await form.locator('[name="module"]').selectOption('settings');
  await form.locator('[name="action"]').selectOption('settings.updated');
  await form.getByRole('button', { name: 'Apply filters' }).focus();
  await page.keyboard.press('Enter');
  // Below 720px the table is cards: pick whichever entry button is on screen.
  const open1 = main.locator('button.audit-open:visible').first();
  await expect(open1).toBeVisible();
  await expect(open1).toContainText('settings.updated');

  // 3. The detail drawer: Enter opens it, Esc closes it and focus comes back.
  await open1.focus();
  await page.keyboard.press('Enter');
  const drawer = page.locator('app-drawer dialog[open]');
  await expect(drawer).toBeVisible();
  await expect(drawer.locator('table[data-diff]')).toBeVisible();
  // Let the slide-in finish: axe measures contrast through a fading drawer otherwise.
  await drawer.evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).map((a) => a.finished)));
  await expect(drawer).toContainText('idle_minutes');
  await expectPageBaseline(page);
  await page.keyboard.press('Escape');
  await expect(drawer).toBeHidden();
  await expect(open1).toBeFocused();

  // 4. Verify the chain over the default range.
  await main.getByRole('button', { name: 'Verify chain' }).click();
  const dialog = page.getByRole('dialog', { name: 'Verify the audit chain' });
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: 'Verify' }).click();
  await reauthIfAsked(page, AUDITOR_PASSWORD, dialog.getByText('The chain is intact.'));
  await expectPageBaseline(page);
});
