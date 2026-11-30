// @ts-check
/**
 * Loads the MFA enrollment component that the sign-in pages own (Task 6,
 * `modules/auth/enroll-mfa.js`, export `mountMfaEnrollment`). Kept in this one place so the
 * name can be adjusted at merge. `import.meta.glob` makes it a lazy chunk once the file
 * exists and keeps builds working before it does.
 */

/**
 * @typedef {(container: HTMLElement, options: { api: import('../../core/api-client.js').ApiClient, onDone: () => void }) => unknown} MountMfaEnrollment
 */

const modules = import.meta.glob('../auth/enroll-mfa.js');

/** @returns {Promise<MountMfaEnrollment>} */
export async function loadMfaEnrollment() {
  const load = modules['../auth/enroll-mfa.js'];
  if (!load) throw new Error('MFA enrollment is not available in this build.');
  const loaded = /** @type {{ mountMfaEnrollment?: MountMfaEnrollment }} */ (await load());
  if (typeof loaded.mountMfaEnrollment !== 'function') throw new Error('mountMfaEnrollment is missing.');
  return loaded.mountMfaEnrollment;
}
