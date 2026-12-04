// @ts-check
/**
 * Signed-in chrome wired by main.js (spec 05, reworked in spec 06):
 * - `registerAuthNav()` adds the identity module's nav entries (Users, Administration group);
 *   My account lives in the shell's user menu (ADR 026 item 17).
 * - `mountSessionControls(shell, …)` keeps the shell in step with the session: the grouped nav
 *   (only for a fully signed-in session), the user menu (My account only once fully signed in),
 *   the environment badge and the session timer; the menu's `app-sign-out` event signs out.
 */
import { navRegistry } from '../../core/nav-registry.js';

/** @typedef {import('../../core/nav-registry.js').NavEntry} NavEntry */

/** Navigation entries of the identity module. */
export const AUTH_NAV = /** @type {NavEntry[]} */ ([
  {
    label: 'Users',
    icon: 'i-users',
    route: '/admin/users',
    permission: 'users.read',
    group: 'Administration',
    order: 10,
  },
]);

/** @param {Pick<typeof navRegistry, 'register'>} [registry] */
export function registerAuthNav(registry = navRegistry) {
  for (const entry of AUTH_NAV) registry.register(entry);
}

/**
 * @typedef {object} ShellControls
 * @property {(groups: import('../../core/nav-registry.js').NavGroup[]) => void} setNav
 * @property {(user: import('../../components/app-shell.js').ShellUser | null) => void} setUser
 * @property {(environment: string) => void} setEnvironment
 * @property {(getter: () => number | null) => void} setExpiry
 * @property {(type: string, fn: EventListener) => void} addEventListener
 * @property {(type: string, fn: EventListener) => void} removeEventListener
 */

/**
 * @param {ShellControls} shell
 * @param {{
 *   session: Pick<import('../../core/session.js').Session, 'subscribe' | 'isAuthenticated' | 'mfaPending' | 'logout' | 'user' | 'me' | 'can' | 'hasPermission' | 'expiresAt'>,
 *   navigate: (path: string) => unknown,
 *   registry?: Pick<typeof navRegistry, 'groups' | 'subscribe'>,
 * }} options
 * @returns {() => void} stop
 */
export function mountSessionControls(shell, { session, navigate, registry = navRegistry }) {
  let signingOut = false;
  const onSignOut = async () => {
    if (signingOut) return;
    signingOut = true;
    try {
      await session.logout();
      await navigate('/login?reason=signed-out');
    } finally {
      signingOut = false;
    }
  };

  const sync = () => {
    const signedIn = session.isAuthenticated();
    const complete = signedIn && !session.mfaPending();
    shell.setNav(complete ? registry.groups(session) : []);
    const user = session.user();
    // ADR 043: the picture comes from /me/avatar, which is the signed-in admin's own while viewing as someone.
    const viewingAs = Boolean(session.me()?.viewing_as);
    const avatar =
      complete && user?.has_avatar && !viewingAs
        ? `/api/v1/me/avatar?size=96&v=${encodeURIComponent(String(user.updated_at ?? ''))}`
        : null;
    shell.setUser(
      signedIn
        ? {
            name: user?.display_name || user?.username || 'Account',
            account: complete && session.can('self.profile'),
            avatar,
          }
        : null,
    );
    shell.setEnvironment(session.me()?.environment ?? '');
  };

  shell.setExpiry(() => session.expiresAt());
  shell.addEventListener('app-sign-out', onSignOut);
  sync();
  const unsubscribe = session.subscribe((_me, change) => {
    if (change !== 'touch') sync();
  });
  const unsubscribeNav = registry.subscribe(sync);
  return () => {
    unsubscribe();
    unsubscribeNav();
    shell.removeEventListener('app-sign-out', onSignOut);
  };
}
