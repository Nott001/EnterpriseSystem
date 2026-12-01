// @ts-check
/**
 * Spec 07 People pages, in every project (synthetic data only).
 *
 * - HR adds a department and a position, registers an employee, reveals the TIN after step-up,
 *   edits without touching sensitive fields, sees the history, meets a stale edit (412 prompt,
 *   criterion 8), exports a CSV with a reason, and archives the employee.
 * - An IT Admin's list shows the employee number and name only (criterion 4).
 * Every page meets the baseline: axe, 44 px targets and no sideways scroll (criterion 9).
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

const HR_PASSWORD = 'amber harbour quiet lantern';
const IT_PASSWORD = 'copper meadow gentle orbit';

/** A code unique to this project and run (the nine projects share one database). @param {string} prefix @param {import('@playwright/test').TestInfo} testInfo */
const unitCode = (prefix, testInfo) =>
  `${prefix}${testInfo.project.name
    .replace(/[^a-z0-9]/gi, '')
    .toUpperCase()
    .slice(0, 9)}${Date.now().toString(36).slice(-5).toUpperCase()}`.slice(0, 16);

/** A synthetic 9-digit TIN unique to this run. */
const randomTin = () => {
  const n = String(Math.floor(Math.random() * 1e9)).padStart(9, '0');
  return `${n.slice(0, 3)}-${n.slice(3, 6)}-${n.slice(6)}`;
};

/** @param {import('@playwright/test').Playwright} playwright @param {import('@playwright/test').TestInfo} testInfo */
async function rootContext(playwright, testInfo) {
  return playwright.request.newContext({
    baseURL: testInfo.project.use.baseURL,
    ignoreHTTPSErrors: true,
    storageState: ROOT_STATE,
  });
}

test('HR registers, reveals, edits, exports and archives an employee', async ({
  page,
  playwright,
  context,
}, testInfo) => {
  test.setTimeout(300_000);
  const root = await rootContext(playwright, testInfo);
  const username = runUsername('hr', testInfo);
  const oneTime = await createUser(root, { username, displayName: 'E2E HR', roles: ['HR'] });
  await root.dispose();
  await firstSignIn(page, username, oneTime, HR_PASSWORD);
  const main = page.locator('main#main');

  // 1. Departments and positions.
  const dep = unitCode('D', testInfo);
  const pos = unitCode('P', testInfo);
  await open(page, '/people/settings');
  await expect(main.locator('h1')).toHaveText('Departments & positions');
  await main.getByRole('button', { name: 'Add department' }).click();
  let dialog = page.getByRole('dialog', { name: 'Add department' });
  await dialog.getByRole('textbox', { name: /^Code/ }).fill(dep);
  await dialog.getByRole('textbox', { name: /^Name/ }).fill(`Operations ${dep}`);
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(main.locator('[data-section="departments"]')).toContainText(dep);
  await main.getByRole('button', { name: 'Add position' }).click();
  dialog = page.getByRole('dialog', { name: 'Add position' });
  await dialog.getByRole('textbox', { name: /^Code/ }).fill(pos);
  await dialog.getByRole('textbox', { name: /^Title/ }).fill('Clerk');
  await dialog.getByRole('button', { name: 'Save' }).click();
  await expect(main.locator('[data-section="positions"]')).toContainText(pos);
  await expectPageBaseline(page);

  // 2. Registration.
  await open(page, '/people/employees/new');
  await expect(main.locator('h1')).toHaveText('Add employee');
  await expect(main).toContainText('employment contract and legal obligation');
  await expectPageBaseline(page);
  await main.getByRole('textbox', { name: /^First name/ }).fill('Maria');
  await main.getByRole('textbox', { name: /^Middle name/ }).fill('Santos');
  await main.getByRole('textbox', { name: /^Surname/ }).fill('Dela Cruz');
  await main.getByRole('combobox', { name: /^Sex/ }).selectOption('female');
  await main.getByLabel(/^Birthdate/).fill('1995-03-14');
  await main.getByRole('combobox', { name: /^Civil status/ }).selectOption('single');
  await main.getByRole('tab', { name: 'Government IDs' }).click();
  const tin = randomTin();
  await main.getByRole('textbox', { name: /^TIN/ }).fill(tin);
  await expectPageBaseline(page);
  await main.getByRole('tab', { name: 'Employment' }).click();
  await main.getByRole('combobox', { name: /^Department/ }).selectOption({ label: `Operations ${dep}` });
  await main.getByRole('combobox', { name: /^Position/ }).selectOption({ label: 'Clerk' });
  await main.getByRole('combobox', { name: /^Employment status/ }).selectOption('regular');
  await main.getByLabel(/^Date hired/).fill('2026-01-05');
  await main.getByRole('tab', { name: 'Pay Defaults' }).click();
  await main.getByRole('textbox', { name: /^Default basic hours/ }).fill('88');
  await main.getByRole('button', { name: 'Register employee' }).click();

  // 3. Profile: number, masked TIN, reveal after step-up.
  await expect(main.locator('h1')).toHaveText('Dela Cruz, Maria S.', { timeout: 15_000 });
  await expect(main.locator('[data-number]')).toHaveText(/^EMP-2026-\d{4}$/);
  const profileUrl = page.url();
  await expect(main).toContainText(`•••• ${tin.replace(/\D/g, '').slice(-4)}`);
  await expectPageBaseline(page);
  await main.getByRole('button', { name: 'Reveal TIN' }).click();
  await reauthIfAsked(page, HR_PASSWORD, main.getByText(tin, { exact: true }));

  // 4. Edit a plain field; sensitive fields stay untouched.
  await main.getByRole('link', { name: 'Edit' }).click();
  await expect(main.locator('h1')).toHaveText(/^Edit /);
  await main.getByRole('tab', { name: 'Contact & Address' }).click();
  await main.getByRole('textbox', { name: /^City/ }).fill('Pasig');
  await main.getByRole('button', { name: 'Save changes' }).click();
  await expect(page).toHaveURL(profileUrl);
  await expect(main.locator('[data-timeline]')).toContainText('Updated');
  await expect(main.locator('[data-timeline]')).toContainText('Pasig');

  // 5. A stale edit in a second tab shows the reload prompt.
  const other = await context.newPage();
  await other.goto(`${profileUrl}/edit`);
  await open(page, `${new URL(profileUrl).pathname}/edit`);
  await main.getByRole('tab', { name: 'Contact & Address' }).click();
  await main.getByRole('textbox', { name: /^Province/ }).fill('Metro Manila');
  await main.getByRole('button', { name: 'Save changes' }).click();
  await expect(page).toHaveURL(profileUrl);
  const otherMain = other.locator('main#main');
  await otherMain.getByRole('tab', { name: 'Contact & Address' }).click();
  await otherMain.getByRole('textbox', { name: /^ZIP code/ }).fill('1600');
  await otherMain.getByRole('button', { name: 'Save changes' }).click();
  await expect(otherMain.locator('[data-form-alert]')).toContainText('Someone else updated this record.');
  await expect(otherMain.getByRole('button', { name: 'Reload' })).toBeVisible();
  await other.close();

  // 6. Export with a reason.
  await open(page, '/people/employees');
  await expect(main.locator('h1')).toHaveText('Employees');
  await expectPageBaseline(page);
  await main.getByRole('button', { name: 'Export CSV' }).click();
  dialog = page.getByRole('dialog', { name: 'Export employees' });
  await dialog.getByRole('textbox', { name: /^Reason/ }).fill('Quarterly headcount check (synthetic).');
  const download = page.waitForEvent('download', { timeout: 30_000 });
  await dialog.getByRole('button', { name: 'Download' }).click();
  const stepUp = page.getByRole('dialog', { name: "Confirm it's you" });
  if ((await Promise.race([download.then(() => 'done'), stepUp.waitFor().then(() => 'step-up')])) === 'step-up') {
    await stepUp.getByLabel('Password').fill(HR_PASSWORD);
    await stepUp.getByRole('button', { name: 'Confirm' }).click();
  }
  expect((await download).suggestedFilename()).toMatch(/^employees-.*\.csv$/);

  // 7. Archive.
  await page.goto(profileUrl);
  await main.getByRole('button', { name: 'Archive' }).click();
  dialog = page.getByRole('dialog', { name: 'Archive this employee?' });
  await dialog.getByRole('textbox', { name: /^Reason/ }).fill('Resigned (synthetic).');
  await dialog.getByRole('button', { name: 'Archive employee' }).click();
  await reauthIfAsked(page, HR_PASSWORD, main.getByRole('button', { name: 'Reinstate' }));
  await expect(main.locator('[data-status]')).toContainText('Separated');
});

test("an IT Admin's employee list shows the number and name only", async ({ page, playwright }, testInfo) => {
  test.setTimeout(240_000);
  const root = await rootContext(playwright, testInfo);
  const username = runUsername('it', testInfo);
  const oneTime = await createUser(root, { username, displayName: 'E2E IT Admin', roles: ['IT_ADMIN'] });
  await root.dispose();
  await firstSignIn(page, username, oneTime, IT_PASSWORD);

  await open(page, '/people/employees');
  const main = page.locator('main#main');
  await expect(main.locator('h1')).toHaveText('Employees');
  const table = main.locator('app-data-table table');
  if (await table.isVisible()) {
    await expect(table.locator('thead th')).toHaveText(['Employee no.', 'Name']);
  }
  await expect(main.getByRole('button', { name: 'Export CSV' })).toHaveCount(0);
  await expect(main.getByRole('link', { name: 'Add employee' })).toHaveCount(0);
  await expect(main.locator('select[name="department"]')).toHaveCount(0);
  await expectPageBaseline(page);
});
