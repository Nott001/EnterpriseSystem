// @ts-check
/**
 * Signed-in chrome wired by main.js (spec 05): the primary navigation entries that depend on
 * permissions, and a "Sign out" button in the shell's top bar while a user is signed in.
 */
import { html } from '../../core/html.js';

/** @typedef {import('../../components/app-shell.js').NavItem} NavItem */

/** Navigation added by spec 05; app-shell shows each item only with its permission. */
export const AUTH_NAV = /** @type {NavItem[]} */ ([
  { href: '/account', label: 'My account', icon: 'i-user', permission: 'self.profile' },
  { href: '/admin/users', label: 'Users', icon: 'i-users', permission: 'users.read' },
]);

/**
 * Keeps the nav and the Sign out button in step with the session.
 * @param {{ setNav: (items: NavItem[]) => void, querySelector: (s: string) => Element | null }} shell
 * @param {{ session: Pick<import('../../core/session.js').Session, 'subscribe' | 'isAuthenticated' | 'mfaPending' | 'logout'>, navigate: (path: string) => unknown, nav?: NavItem[] }} options
 * @returns {() => void} stop
 */
export function mountSessionControls(shell, { session, navigate, nav = AUTH_NAV }) {
  const fragment = html`<button type="button" class="btn btn--ghost app__signout" hidden>
    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-logout"></use></svg
    ><span>Sign out</span>
  </button>`;
  const button = /** @type {HTMLButtonElement} */ (fragment.firstElementChild);
  const actions = shell.querySelector('.app__top-actions');
  actions?.prepend(button);
  button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      await session.logout();
      await navigate('/login?reason=signed-out');
    } finally {
      button.disabled = false;
    }
  });

  const sync = () => {
    const fullySignedIn = session.isAuthenticated() && !session.mfaPending();
    shell.setNav(fullySignedIn ? nav : []);
    button.hidden = !session.isAuthenticated();
  };
  sync();
  const unsubscribe = session.subscribe((_me, change) => {
    if (change !== 'touch') sync();
  });
  return () => {
    unsubscribe();
    button.remove();
  };
}
