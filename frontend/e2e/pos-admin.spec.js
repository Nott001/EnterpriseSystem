// @ts-check
/**
 * Spec 08 with the Super Admin's saved session, in every project (synthetic data only).
 *
 * - Acceptance 1: build a profile with 3 subpages and 12 products in the UI, validate and publish it
 *   (with step-up), and see version 1 in the history.
 * - Acceptance 6: reorder subpages and products with the keyboard alone; the order persists.
 * - Acceptance 3 (UI side): an empty profile cannot be published and the problems are listed.
 * - Every POS admin page passes the baseline (axe WCAG 2.2 AA, 44px targets, no sideways scroll).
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
 * Sends JSON as the signed-in page (session cookie, XSRF and Origin, as the SPA sends them).
 * @param {import('@playwright/test').Page} page
 * @param {'post' | 'put'} method
 * @param {string} path
 * @param {Record<string, unknown>} data
 * @param {number} status
 */
async function api(page, method, path, data, status) {
  const origin = new URL(page.url()).origin;
  const xsrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  const response = await page.request[method](`/api/v1${path}`, {
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: `${origin}/`,
      'X-XSRF-TOKEN': decodeURIComponent(xsrf),
      'Idempotency-Key': randomUUID(),
    },
    data,
  });
  expect(response.status(), await response.text()).toBe(status);
  return (await response.json()).data;
}

/**
 * GETs JSON as the signed-in page (Sanctum needs Origin to treat it as first-party).
 * @param {import('@playwright/test').Page} page
 * @param {string} path
 */
async function apiGet(page, path) {
  const origin = new URL(page.url()).origin;
  const response = await page.request.get(`/api/v1${path}`, {
    headers: { Accept: 'application/json', Origin: origin, Referer: `${origin}/` },
  });
  expect(response.status(), await response.text()).toBe(200);
  return (await response.json()).data;
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} tag
 * @param {string} group
 * @param {number} count
 */
async function makeProducts(page, tag, group, count) {
  for (let i = 1; i <= count; i++) {
    await api(
      page,
      'post',
      '/catalog/products',
      {
        type: 'item',
        sku: `${tag}-${group.toUpperCase()}${i}`.slice(0, 40),
        name: `${group} ${i} ${tag}`,
        base_price_centavos: 10000 + i * 500,
      },
      201,
    );
  }
}

test('an admin builds, validates and publishes a profile with 3 subpages and 12 products (acceptance 1)', async ({
  page,
}, testInfo) => {
  test.setTimeout(240_000);
  const tag = runTag(testInfo);
  const main = page.locator('main#main');
  await open(page, '/pos-admin');
  await expectPageBaseline(page);
  for (const group of ['Fish', 'Shell', 'Side']) await makeProducts(page, tag, group, 4);

  await main.getByRole('button', { name: 'New profile' }).click();
  const create = page.getByRole('dialog', { name: 'New POS profile' });
  await create.getByRole('textbox', { name: /^Name/ }).fill(`Seafood ${tag}`);
  await create.getByRole('button', { name: 'Create profile' }).click();
  await expect(page).toHaveURL(/\/pos-admin\/profiles\/[0-9A-Z]{26}$/);
  await expect(main.getByRole('heading', { level: 1 })).toHaveText(`Seafood ${tag}`);

  for (const group of ['Fish', 'Shell', 'Side']) {
    await main.getByRole('button', { name: 'Add subpage' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add subpage' });
    await dialog.getByRole('textbox', { name: /^Name/ }).fill(group);
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toBeHidden();
    await expect(main.getByRole('heading', { name: `Products on ${group}` })).toBeVisible();
    await main.getByRole('button', { name: 'Add products' }).click();
    const picker = page.getByRole('dialog', { name: `Add products to ${group}` });
    const search = picker.getByRole('searchbox', { name: /Search the library/ });
    await search.fill(`${tag}-${group.toUpperCase()}`);
    await search.press('Enter');
    for (let i = 1; i <= 4; i++)
      await picker.getByRole('checkbox', { name: new RegExp(`^${group} ${i} ${tag}`) }).check();
    await picker.getByRole('button', { name: 'Add to subpage' }).click();
    await expect(picker).toBeHidden();
    await expect(main.locator('[data-items] .reorder__row')).toHaveCount(4);
  }
  await expect(main.locator('pos-tile-grid .pos-tile')).toHaveCount(4);
  await expectPageBaseline(page);

  await main.getByRole('button', { name: 'Validate' }).click();
  await expect(page.getByText('Ready to publish.').last()).toBeVisible();
  await main.getByRole('button', { name: 'Publish', exact: true }).click();
  const publish = page.getByRole('dialog', { name: 'Publish version 1' });
  await publish.getByRole('textbox', { name: /^Note/ }).fill('Opening menu (e2e)');
  await publish.getByRole('button', { name: 'Publish' }).click();
  await reauthIfAsked(page, readRoot().password, page.getByText('Version 1 published.').last());
  await expect(main.getByText('Version 1', { exact: true }).first()).toBeVisible();

  await main.getByRole('tab', { name: 'Versions' }).click();
  await expect(main.getByRole('tabpanel', { name: 'Versions' })).toContainText('Opening menu (e2e)');
  await main.getByRole('button', { name: 'View version 1' }).click();
  const version = page.getByRole('dialog', { name: `Version 1 of Seafood ${tag}` });
  await expect(version.locator('.pos-tile')).toHaveCount(4);
  await expectPageBaseline(page);
  await version.getByRole('button', { name: 'Close' }).click();
});

test('subpages and products reorder with the keyboard alone, and the order persists (acceptance 6)', async ({
  page,
}, testInfo) => {
  test.setTimeout(120_000);
  const tag = runTag(testInfo);
  await open(page, '/pos-admin');
  const profile = await api(page, 'post', '/catalog/profiles', { name: `Reorder ${tag}` }, 201);
  const pages = [];
  for (const name of ['Meals', 'Drinks', 'Desserts'])
    pages.push(await api(page, 'post', `/catalog/profiles/${profile.id}/pages`, { name }, 201));
  await makeProducts(page, tag, 'Item', 3);
  const products = await apiGet(page, `/catalog/products?q=${tag}&filter[type]=item`);
  const ordered = ['Item 1', 'Item 2', 'Item 3'].map(
    (n) => products.find((/** @type {any} */ p) => p.name.startsWith(n)).id,
  );
  const meals = (await apiGet(page, `/catalog/profiles/${profile.id}/pages`))[0];
  const origin = new URL(page.url()).origin;
  const xsrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '';
  const placed = await page.request.put(`/api/v1/catalog/pages/${meals.id}/items`, {
    headers: {
      Accept: 'application/json',
      Origin: origin,
      Referer: `${origin}/`,
      'X-XSRF-TOKEN': decodeURIComponent(xsrf),
      'If-Match': meals.etag,
    },
    data: { items: ordered.map((id) => ({ product_id: id })) },
  });
  expect(placed.status(), await placed.text()).toBe(200);

  const main = page.locator('main#main');
  await open(page, `/pos-admin/profiles/${profile.id}`);
  const subpages = main.getByRole('list', { name: 'Subpages' });
  await expect(subpages.locator('.reorder__name')).toHaveText(['Meals', 'Drinks', 'Desserts']);

  // Subpages: the handle moves its row with ArrowDown; focus stays on it.
  const handle = subpages.getByRole('button', { name: /^Reorder Meals/ });
  await handle.focus();
  await page.keyboard.press('ArrowDown');
  await expect(subpages.locator('.reorder__name')).toHaveText(['Drinks', 'Meals', 'Desserts']);
  await expect(subpages.getByRole('button', { name: /^Reorder Meals/ })).toBeFocused();
  await expect(page.locator('[aria-live]').filter({ hasText: 'Meals moved to position 2 of 3.' })).toHaveCount(1);

  // Products: the Move up button, pressed with Enter, keeps focus on the same control.
  const items = main.getByRole('list', { name: 'Products on Meals' });
  await subpages.getByRole('button', { name: 'Meals', exact: true }).focus();
  await page.keyboard.press('Enter');
  await expect(items.locator('.reorder__name')).toHaveText([/^Item 1/, /^Item 2/, /^Item 3/]);
  await items.getByRole('button', { name: /^Move Item 3 .* up$/ }).focus();
  await page.keyboard.press('Enter');
  await expect(items.locator('.reorder__name')).toHaveText([/^Item 1/, /^Item 3/, /^Item 2/]);
  await expect(items.getByRole('button', { name: /^Move Item 3 .* up$/ })).toBeFocused();
  await expectPageBaseline(page);

  await page.reload();
  await expect(main.getByRole('list', { name: 'Subpages' }).locator('.reorder__name')).toHaveText([
    'Drinks',
    'Meals',
    'Desserts',
  ]);
  await main.getByRole('list', { name: 'Subpages' }).getByRole('button', { name: 'Meals', exact: true }).click();
  await expect(main.getByRole('list', { name: 'Products on Meals' }).locator('.reorder__name')).toHaveText([
    /^Item 1/,
    /^Item 3/,
    /^Item 2/,
  ]);
});

test('an empty profile cannot be published; the problems are listed (acceptance 3)', async ({ page }, testInfo) => {
  const tag = runTag(testInfo);
  await open(page, '/pos-admin');
  const profile = await api(page, 'post', '/catalog/profiles', { name: `Empty ${tag}` }, 201);
  const main = page.locator('main#main');
  await open(page, `/pos-admin/profiles/${profile.id}`);
  await main.getByRole('button', { name: 'Publish', exact: true }).click();
  const problems = main.locator('[data-problems]');
  await expect(problems).toBeVisible();
  await expect(problems).toContainText('Add at least one subpage');
  await expect(problems).toBeFocused();
  await expectPageBaseline(page);
});

test('the product library, product editor, discounts, terminals and builder settings pass the baseline', async ({
  page,
}) => {
  test.setTimeout(120_000);
  const main = page.locator('main#main');
  await open(page, '/pos-admin/products');
  await expect(main.getByRole('heading', { level: 1, name: 'Products' })).toBeVisible();
  await expectPageBaseline(page);
  await open(page, '/pos-admin/products/new');
  await expect(main.getByRole('heading', { level: 1, name: 'New product' })).toBeVisible();
  await expectPageBaseline(page);

  await open(page, '/pos-admin/discounts');
  // Phones show cards and hide the table, so take the visible copy.
  await expect(main.getByText('SENIOR', { exact: true }).filter({ visible: true }).first()).toBeVisible();
  await expectPageBaseline(page);
  await main
    .getByRole('button', { name: /^Edit Senior citizen$/ })
    .filter({ visible: true })
    .first()
    .click();
  await expect(page.getByRole('dialog', { name: /^Edit Senior/ })).toBeVisible();
  await expectPageBaseline(page);
  await page
    .getByRole('dialog', { name: /^Edit Senior/ })
    .getByRole('button', { name: 'Cancel' })
    .click();

  await open(page, '/pos-admin/terminals');
  await expect(main.getByRole('heading', { level: 1, name: 'Terminals' })).toBeVisible();
  await expectPageBaseline(page);

  // The demo seeder's Books profile (local and staging) has custom fields; any profile will do.
  const profiles = await apiGet(page, '/catalog/profiles');
  const books = profiles.find((/** @type {any} */ p) => p.slug === 'books') ?? profiles[0];
  await open(page, `/pos-admin/profiles/${books.id}`);
  await main.getByRole('tab', { name: 'Settings' }).click();
  await expect(main.getByRole('button', { name: 'Save settings' })).toBeVisible();
  await expectPageBaseline(page);

  const listed = await apiGet(page, '/catalog/products?page[size]=1');
  if (listed.length) {
    await open(page, `/pos-admin/products/${listed[0].id}`);
    await expect(main.getByRole('heading', { name: 'Custom values per profile' })).toBeVisible();
    await expectPageBaseline(page);
  }
});
