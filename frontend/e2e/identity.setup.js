// @ts-check
/**
 * Spec 05 e2e setup, run once before the projects: `make e2e` created `e2e.root` with a one-time
 * password; this signs in, does the forced password change and MFA enrolment through the UI, and
 * stores the new password and MFA secret for identity.spec.js.
 */
import { expect, test as setup } from '@playwright/test';
import { ROOT_STATE, changeForcedPassword, enrollMfa, readRoot, signIn, writeRoot } from './helpers.js';

export const ROOT_PASSWORD = 'amber lantern over quiet hills';

setup('onboard the first Super Admin', async ({ page }) => {
  setup.setTimeout(120_000);
  const root = readRoot();
  if (root.secret) return; // already onboarded in this run

  await signIn(page, root.username, root.password);
  await changeForcedPassword(page, root.password, ROOT_PASSWORD);
  const secret = await enrollMfa(page);
  await expect(page.locator('main#main h1')).toHaveText('Dashboard');
  writeRoot({ username: root.username, password: ROOT_PASSWORD, secret });
  // Spec 06: shell and error-page specs reuse this session, because `/` is the signed-in dashboard.
  await page.context().storageState({ path: ROOT_STATE });
});
