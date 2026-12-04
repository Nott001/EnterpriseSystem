import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AUTH_NAV, mountSessionControls, registerAuthNav } from './session-controls.js';
import { createNavRegistry } from '../../core/nav-registry.js';
import { createSession } from '../../core/session.js';

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * @param {string} stage
 * @param {string[]} [permissions]
 */
function me(stage = 'complete', permissions = ['self.profile', 'users.read', 'dashboard.view']) {
  return {
    user: { id: 'U1', type: 'user', username: 'ana.cruz', display_name: 'Ana Cruz' },
    permissions,
    session: {
      stage,
      idle_expires_at: new Date(Date.now() + 15 * 60_000).toISOString(),
      absolute_expires_at: null,
      reauth_until: null,
    },
    terminal: null,
    environment: 'LOCAL',
  };
}

function fakeShell() {
  const target = new EventTarget();
  return {
    setNav: vi.fn(),
    setUser: vi.fn(),
    setEnvironment: vi.fn(),
    setExpiry: vi.fn(),
    addEventListener: target.addEventListener.bind(target),
    removeEventListener: target.removeEventListener.bind(target),
    dispatchEvent: target.dispatchEvent.bind(target),
  };
}

function registry() {
  const nav = createNavRegistry();
  nav.register({
    label: 'Dashboard',
    icon: 'i-dashboard',
    route: '/',
    permission: 'dashboard.view',
    group: 'Dashboard',
    order: 0,
  });
  registerAuthNav(nav);
  return nav;
}

beforeEach(() => {
  document.body.replaceChildren();
});

describe('session controls', () => {
  it('registers Users in Administration (order 10, users.read); My account is not a nav entry', () => {
    expect(AUTH_NAV).toEqual([
      {
        label: 'Users',
        icon: 'i-users',
        route: '/admin/users',
        permission: 'users.read',
        group: 'Administration',
        order: 10,
      },
    ]);
    const nav = createNavRegistry();
    registerAuthNav(nav);
    expect(nav.groups({ hasPermission: () => true }).flatMap((g) => g.items.map((i) => i.route))).toEqual([
      '/admin/users',
    ]);
  });

  it('shows no nav, no user menu and no badge while signed out', () => {
    const shell = fakeShell();
    mountSessionControls(shell, { session: createSession(), navigate: vi.fn(), registry: registry() });
    expect(shell.setNav).toHaveBeenLastCalledWith([]);
    expect(shell.setUser).toHaveBeenLastCalledWith(null);
    expect(shell.setEnvironment).toHaveBeenLastCalledWith('');
    expect(shell.setExpiry).toHaveBeenCalledWith(expect.any(Function));
  });

  it('passes the profile picture URL, but not while viewing as another user (ADR 043)', async () => {
    const shell = fakeShell();
    const session = createSession();
    const body = me();
    body.user = { ...body.user, has_avatar: true, updated_at: '2026-12-04T10:00:00Z' };
    const api = { get: vi.fn(async () => ({ data: body })), post: vi.fn() };
    session.attach(api);
    mountSessionControls(shell, { session, navigate: vi.fn(), registry: registry() });
    await session.load();
    expect(shell.setUser).toHaveBeenLastCalledWith({
      name: 'Ana Cruz',
      account: true,
      avatar: '/api/v1/me/avatar?size=96&v=2026-12-04T10%3A00%3A00Z',
    });

    api.get.mockResolvedValue({ data: { ...body, viewing_as: { admin: { id: 'A', display_name: 'Admin' } } } });
    await session.load();
    expect(shell.setUser.mock.lastCall?.[0].avatar).toBeNull();
  });

  it('nav shows only permitted entries, grouped and ordered', async () => {
    const shell = fakeShell();
    const session = createSession();
    session.attach({
      get: vi.fn(async () => ({ data: me('complete', ['self.profile', 'users.read']) })),
      post: vi.fn(),
    });
    mountSessionControls(shell, { session, navigate: vi.fn(), registry: registry() });
    await session.load();
    // No dashboard.view: the Dashboard group is left out entirely.
    expect(shell.setNav).toHaveBeenLastCalledWith([
      { group: 'Administration', items: [expect.objectContaining({ route: '/admin/users' })] },
    ]);
  });

  it('sets nav, user and environment after load, ignores touch, and app-sign-out logs out', async () => {
    const shell = fakeShell();
    const session = createSession();
    const api = { get: vi.fn(async () => ({ data: me() })), post: vi.fn(async () => ({ data: null })) };
    session.attach(api);
    const navigate = vi.fn();
    mountSessionControls(shell, { session, navigate, registry: registry() });
    await session.load();
    expect(shell.setNav.mock.lastCall?.[0].map((/** @type {any} */ g) => g.group)).toEqual([
      'Dashboard',
      'Administration',
    ]);
    expect(shell.setUser).toHaveBeenLastCalledWith({ name: 'Ana Cruz', account: true, avatar: null });
    expect(shell.setEnvironment).toHaveBeenLastCalledWith('LOCAL');
    const expiry = shell.setExpiry.mock.lastCall?.[0];
    expect(expiry()).toBe(session.expiresAt());
    const calls = shell.setNav.mock.calls.length;
    session.touch();
    expect(shell.setNav).toHaveBeenCalledTimes(calls);
    shell.dispatchEvent(new Event('app-sign-out'));
    await flush();
    expect(api.post).toHaveBeenCalledWith('/auth/logout', undefined, { skipAuthHandler: true });
    expect(navigate).toHaveBeenCalledWith('/login?reason=signed-out');
    expect(shell.setNav).toHaveBeenLastCalledWith([]);
    expect(shell.setUser).toHaveBeenLastCalledWith(null);
  });

  it('keeps the nav empty during a restricted sign-in step but offers the menu without My account', async () => {
    const shell = fakeShell();
    const session = createSession();
    session.attach({ get: vi.fn(async () => ({ data: me('password_change') })), post: vi.fn() });
    mountSessionControls(shell, { session, navigate: vi.fn(), registry: registry() });
    await session.load();
    expect(shell.setNav).toHaveBeenLastCalledWith([]);
    expect(shell.setUser).toHaveBeenLastCalledWith({ name: 'Ana Cruz', account: false, avatar: null });
  });

  it('re-renders the nav when a module registers an entry later', async () => {
    const shell = fakeShell();
    const session = createSession();
    session.attach({ get: vi.fn(async () => ({ data: me() })), post: vi.fn() });
    const nav = registry();
    mountSessionControls(shell, { session, navigate: vi.fn(), registry: nav });
    await session.load();
    nav.register({ label: 'Reports', icon: 'i-book', route: '/reports', permission: null, group: 'Reports', order: 0 });
    expect(shell.setNav.mock.lastCall?.[0].map((/** @type {any} */ g) => g.group)).toEqual([
      'Dashboard',
      'Reports',
      'Administration',
    ]);
  });

  it('stop() unsubscribes', async () => {
    const shell = fakeShell();
    const session = createSession();
    session.attach({ get: vi.fn(async () => ({ data: me() })), post: vi.fn() });
    const stop = mountSessionControls(shell, { session, navigate: vi.fn(), registry: registry() });
    stop();
    const calls = shell.setNav.mock.calls.length;
    await session.load();
    expect(shell.setNav).toHaveBeenCalledTimes(calls);
  });
});
