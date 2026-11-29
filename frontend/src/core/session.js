// @ts-check
/**
 * Current-user session. Stub until spec 05 (identity and access) replaces it: nobody is
 * signed in and nothing is permitted, so every `auth` route shows the 401 page.
 */

/**
 * @typedef {object} Session
 * @property {() => Promise<object | null>} load Loads the current user; null when signed out.
 * @property {() => boolean} isAuthenticated
 * @property {(code: string) => boolean} hasPermission
 * @property {() => boolean} mfaPending True while a signed-in user still owes an MFA step.
 */

/** @type {Session} */
export const session = {
  load: async () => null,
  isAuthenticated: () => false,
  hasPermission: () => false,
  mfaPending: () => false,
};
