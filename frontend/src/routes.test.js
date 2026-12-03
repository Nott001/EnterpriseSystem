import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createRouter } from './core/router.js';
import { routes } from './routes.js';
import { setAppContext } from './modules/auth/context.js';

const page = (/** @type {string} */ title) => ({
  title,
  render: (/** @type {HTMLElement} */ c) => {
    const h1 = document.createElement('h1');
    h1.textContent = title;
    c.replaceChildren(h1);
  },
});

/** @param {{ authenticated?: boolean, permissions?: string[] }} state */
const session = ({ authenticated = true, permissions = [] }) => ({
  isAuthenticated: () => authenticated,
  mfaPending: () => false,
  stage: () => /** @type {const} */ (authenticated ? 'complete' : null),
  hasPermission: (/** @type {string} */ c) => permissions.includes(c),
});

/** @type {ReturnType<typeof createRouter> | null} */
let router = null;
/** @param {ReturnType<typeof session>} s @param {string} path */
async function open(s, path) {
  history.replaceState(null, '', path);
  const outlet = document.createElement('main');
  document.body.replaceChildren(outlet);
  router = createRouter({
    routes,
    outlet,
    session: s,
    pages: { notFound: page('Not found'), forbidden: page('Forbidden'), error: page('Error') },
    appName: 'OmniProduct',
  });
  await router.start();
  return outlet;
}

describe('route table (spec 06)', () => {
  beforeEach(() => vi.spyOn(console, 'error').mockImplementation(() => {}));
  afterEach(() => {
    router?.stop();
    router = null;
    history.replaceState(null, '', '/');
  });

  it('/ is the dashboard: sign-in and dashboard.view, otherwise /account', () => {
    const home = routes.find((r) => r.path === '/');
    expect(home).toMatchObject({ title: 'Dashboard', permission: 'dashboard.view', forbiddenRedirect: '/account' });
    expect(home?.auth).not.toBe(false);
  });

  it('a user without dashboard.view who opens / goes to /account', async () => {
    await open(session({ permissions: ['self.profile'] }), '/');
    expect(location.pathname).toBe('/account');
  });

  it('a signed-out visitor who opens / goes to /login', async () => {
    await open(session({ authenticated: false }), '/');
    expect(location.pathname + location.search).toBe('/login');
  });

  it('a user with dashboard.view gets the dashboard page', async () => {
    const api = /** @type {any} */ ({ get: vi.fn(async () => ({ data: [] })) });
    setAppContext({ api, navigate: vi.fn() });
    await open(session({ permissions: ['dashboard.view'] }), '/');
    expect(location.pathname).toBe('/');
    expect(router?.current?.route?.path).toBe('/');
    expect(document.querySelector('main h1')?.textContent).toBe('Dashboard');
    expect(api.get).toHaveBeenCalledWith('/dashboard');
  });

  it('/privacy is public and loads the privacy module page', async () => {
    const privacy = routes.find((r) => r.path === '/privacy');
    expect(privacy?.auth).toBe(false);
    const loaded = /** @type {any} */ (await privacy?.lazy());
    expect(loaded.default.title).toBe('Privacy notice');
    expect(typeof loaded.createPrivacyPage).toBe('function');
  });
});
