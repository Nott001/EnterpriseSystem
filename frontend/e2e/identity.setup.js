// @ts-check
/**
 * Spec 05 e2e setup, run once before the projects: `make e2e` created `e2e.root` with a one-time
 * password; this signs in, does the forced password change and MFA enrolment through the UI, and
 * stores the new password and MFA secret for identity.spec.js.
 */
import { expect, test as setup } from '@playwright/test';
import {
  NOTICE_V1,
  ROOT_STATE,
  acknowledgePrivacyNotice,
  changeForcedPassword,
  enrollMfa,
  open,
  readRoot,
  reauthIfAsked,
  signIn,
  writeRoot,
} from './helpers.js';

export const ROOT_PASSWORD = 'amber lantern over quiet hills';

setup('onboard the first Super Admin', async ({ page }) => {
  setup.setTimeout(120_000);
  const root = readRoot();
  // `make e2e` writes a fresh root.json without a secret. A secret here means this container sees an old
  // copy (Docker Desktop can serve stale files for a few seconds): fail clearly instead of skipping the
  // onboarding and leaving no saved session for the other projects.
  if (root.secret) throw new Error('frontend/e2e/.auth/root.json is from an earlier run. Run make e2e again.');

  await signIn(page, root.username, root.password);
  await changeForcedPassword(page, root.password, ROOT_PASSWORD);
  const secret = await enrollMfa(page);
  await expect(page.locator('main#main h1')).toHaveText('Dashboard');
  writeRoot({ username: root.username, password: ROOT_PASSWORD, secret });

  // Spec 06: publish privacy notice v1, so every user made later meets the acknowledgment gate.
  await open(page, '/admin/settings/privacy');
  await page.getByRole('textbox', { name: 'New version (Markdown)', exact: true }).fill(NOTICE_V1);
  await page.getByRole('button', { name: 'Publish new version' }).click();
  await page
    .getByRole('dialog', { name: 'Publish a new privacy notice?' })
    .getByRole('button', { name: 'Publish' })
    .click();
  await reauthIfAsked(page, ROOT_PASSWORD, page.getByText('Version 1 of the privacy notice is published.'));

  // The publisher is gated too: the next page load asks for the acknowledgment.
  await page.goto('/admin/settings/security');
  await acknowledgePrivacyNotice(page);

  // The longest idle timeout keeps the shared session alive through the matrix, and leaves a
  // settings.updated audit row for audit.spec.js.
  await page.getByRole('spinbutton', { name: 'Idle timeout (minutes)', exact: true }).fill('30');
  await page.getByRole('button', { name: 'Save security settings' }).click();
  await reauthIfAsked(page, ROOT_PASSWORD, page.getByText('Security settings saved.'));

  // Shell, error-page and admin specs reuse this session, because `/` is the signed-in dashboard.
  await page.context().storageState({ path: ROOT_STATE });
});
