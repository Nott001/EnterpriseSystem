// @ts-check
/**
 * Spec 07 with the Super Admin's saved session, in every project (synthetic data only).
 *
 * - Links a user account from the employee profile ("Create user account" prefills the picker),
 *   then archives the employee: the linked account shows Disabled (criterion 5, OPS-03).
 * - Keyboard only: every registration tab, and the list search.
 */
import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { ROOT_STATE, expectPageBaseline, open, readRoot, reauthIfAsked } from './helpers.js';

test.use({ storageState: ROOT_STATE });

/** A value unique to this project and run. @param {import('@playwright/test').TestInfo} testInfo */
const runTag = (testInfo) =>
  `${testInfo.project.name
    .replace(/[^a-z0-9]/gi, '')
    .toUpperCase()
    .slice(0, 8)}${Date.now().toString(36).slice(-5).toUpperCase()}`;

/**
 * POSTs JSON as the signed-in page (session cookie, XSRF and Origin, as the SPA sends them).
 * @param {import('@playwright/test').Page} page
 * @param {string} path
 * @param {Record<string, unknown>} data
 */
async function apiPost(page, path, data) {
  const origin = new URL(page.url()).origin;
  const xsrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  const response = await page.request.post(`/api/v1${path}`, {
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: `${origin}/`,
      'X-XSRF-TOKEN': decodeURIComponent(xsrf),
      'Idempotency-Key': randomUUID(),
    },
    data,
  });
  expect(response.status(), await response.text()).toBe(201);
  return (await response.json()).data;
}

test('a Super Admin links a user account from the profile, then archiving disables it', async ({ page }, testInfo) => {
  test.setTimeout(180_000);
  const tag = runTag(testInfo);
  await open(page, '/people/employees');
  const department = await apiPost(page, '/departments', { code: `D${tag}`.slice(0, 16), name: `Sales ${tag}` });
  const position = await apiPost(page, '/positions', {
    code: `P${tag}`.slice(0, 16),
    title: 'Sales clerk',
    department_id: department.id,
  });
  const employee = await apiPost(page, '/employees', {
    first_name: 'Jose',
    surname: `Reyes ${tag.toLowerCase().replace(/[^a-z]/g, '')}`.trim(),
    sex: 'male',
    birthdate: '1990-07-01',
    civil_status: 'married',
    department_id: department.id,
    position_id: position.id,
    employment_status: 'regular',
    date_hired: '2026-02-02',
  });

  const main = page.locator('main#main');
  await open(page, `/people/employees/${employee.id}`);
  await main.getByRole('link', { name: 'Create user account' }).click();
  await expect(page).toHaveURL(new RegExp(`/admin/users/new\\?employee=${employee.id}$`));
  await expect(main.getByRole('combobox', { name: /^Linked employee/ })).toHaveValue(employee.id);
  await expectPageBaseline(page);
  const username = `e2e.link.${tag.toLowerCase()}`.slice(0, 32);
  await main.getByRole('textbox', { name: /^Username/ }).fill(username);
  await main.getByRole('textbox', { name: /^Display name/ }).fill('Jose Reyes');
  await main.getByRole('checkbox', { name: /^Cashier/ }).check();
  await main
    .getByRole('textbox', { name: /^Reason for the link/ })
    .fill('Cashier account for the new hire (synthetic).');
  await main.getByRole('button', { name: 'Create user' }).click();
  const secret = page.getByRole('dialog', { name: 'One-time password' });
  await expect(secret).toBeVisible({ timeout: 15_000 });
  await secret.getByRole('button', { name: 'Done' }).click();
  await expect(page).toHaveURL(/\/admin\/users\/[0-9A-Z]{26}$/);

  await open(page, `/people/employees/${employee.id}`);
  const account = main.locator('[data-account]');
  await expect(account.getByRole('link', { name: username })).toBeVisible();
  await expect(account).toContainText('Active');

  await main.getByRole('button', { name: 'Archive' }).click();
  const dialog = page.getByRole('dialog', { name: 'Archive this employee?' });
  await dialog.getByRole('textbox', { name: /^Reason/ }).fill('Contract ended (synthetic).');
  await dialog.getByRole('button', { name: 'Archive employee' }).click();
  await reauthIfAsked(page, readRoot().password, main.getByRole('button', { name: 'Reinstate' }));
  await expect(account).toContainText('Disabled');
  await expectPageBaseline(page);
});

test('the registration tabs and the list search work with the keyboard alone', async ({ page, browserName }) => {
  const main = page.locator('main#main');
  await open(page, '/people/employees/new');
  const tabs = [
    'Personal',
    'Contact & Address',
    'Government IDs',
    'Employment',
    'Pay Defaults',
    'Emergency',
    'Photo & Consent',
    'Education',
  ];
  await main.getByRole('tab', { name: 'Personal' }).focus();
  for (const name of tabs) {
    const tab = main.getByRole('tab', { name });
    await expect(tab).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(tab).toHaveAttribute('aria-selected', 'true');
    await page.keyboard.press('ArrowRight');
  }
  // Tab from the selected tab enters its panel, so every field is reachable.
  await main.getByRole('tab', { name: 'Personal' }).focus();
  await page.keyboard.press('Enter');
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  await expect(main.getByRole('tabpanel', { name: 'Personal' })).toBeFocused();
  await page.keyboard.press(browserName === 'webkit' ? 'Alt+Tab' : 'Tab');
  await expect(main.getByRole('textbox', { name: /^First name/ })).toBeFocused();

  await open(page, '/people/employees');
  const search = main.getByRole('searchbox', { name: 'Search employees' });
  await search.focus();
  await page.keyboard.type('Reyes');
  const listed = page.waitForResponse(
    (r) => r.url().includes('/api/v1/employees?') && r.url().includes('filter%5Bq%5D=Reyes'),
  );
  await page.keyboard.press('Enter');
  expect((await listed).status()).toBe(200);
});
