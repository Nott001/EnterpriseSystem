// @ts-check
/**
 * ADR 043: the account holder changes their own display name and profile picture, in every project,
 * with the Super Admin's saved session. The test puts the name back and removes the picture, because
 * other specs share the account.
 */
import { expect, test } from '@playwright/test';
import { ROOT_STATE, expectPageBaseline, open } from './helpers.js';

test.use({ storageState: ROOT_STATE });

// A 2 x 2 PNG: enough for the server to decode and re-encode.
const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR4nGM4EaABRAwQCgAljgUBqTNxyAAAAABJRU5ErkJggg==',
  'base64',
);

/**
 * Closes any toasts: on phones they sit over the form's buttons (and hovering pauses them).
 * @param {import('@playwright/test').Page} page
 */
async function dismissToasts(page) {
  for (const close of await page.locator('.toast button').all()) await close.click();
  await expect(page.locator('.toast')).toHaveCount(0);
}

test('changes the display name and profile picture, shown in the header too', async ({ page }) => {
  test.setTimeout(60_000); // two accessibility scans
  await open(page, '/account');
  const profile = page.locator('[data-tab="Profile"]');
  await expect(profile.getByText('Ask an administrator to change your username or email.')).toBeVisible();
  await expectPageBaseline(page);

  await profile.getByLabel('Choose a picture').setInputFiles({ name: 'me.png', mimeType: 'image/png', buffer: PNG });
  await expect(profile.locator('[data-avatar-preview] img')).toBeVisible();
  await expect(page.locator('[data-user-menu] .avatar img')).toHaveAttribute('src', /\/api\/v1\/me\/avatar\?size=96/);
  await expect(page.locator('.toast', { hasText: 'Profile picture updated.' })).toBeVisible();

  await dismissToasts(page);
  const name = profile.getByLabel('Display name');
  const original = await name.inputValue();
  await name.fill(`${original} QA`);
  await profile.getByRole('button', { name: 'Save name' }).click();
  await expect(page.locator('.account-head__name')).toHaveText(`${original} QA`);
  await expect(page.locator('.toast', { hasText: 'Name saved.' })).toBeVisible();
  await dismissToasts(page);
  await expectPageBaseline(page);

  // Put the shared account back.
  await name.fill(original);
  await profile.getByRole('button', { name: 'Save name' }).click();
  await expect(page.locator('.account-head__name')).toHaveText(original);
  await expect(page.locator('.toast', { hasText: 'Name saved.' })).toBeVisible();
  await dismissToasts(page);
  await profile.getByRole('button', { name: 'Remove picture' }).click();
  await expect(profile.locator('[data-avatar-preview] img')).toHaveCount(0);
  await expect(page.locator('[data-user-menu] .avatar img')).toHaveCount(0);
});
