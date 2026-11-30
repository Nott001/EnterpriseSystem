import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AUTH_NAV, mountSessionControls } from './session-controls.js';
import { createSession } from '../../core/session.js';

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/** @param {string} stage */
function me(stage = 'complete') {
  return {
    user: { id: 'U1', type: 'user', username: 'ana.cruz', display_name: 'Ana Cruz' },
    permissions: ['self.profile'],
    session: { stage, idle_expires_at: null, absolute_expires_at: null, reauth_until: null },
    terminal: null,
  };
}

function fakeShell() {
  const root = document.createElement('div');
  const actions = document.createElement('div');
  actions.className = 'app__top-actions';
  root.append(actions);
  document.body.replaceChildren(root);
  return { setNav: vi.fn(), querySelector: (/** @type {string} */ s) => root.querySelector(s), actions };
}

beforeEach(() => {
  document.body.replaceChildren();
});

describe('mountSessionControls', () => {
  it('nav targets: My account needs self.profile, Users needs users.read', () => {
    expect(AUTH_NAV).toEqual([
      expect.objectContaining({ href: '/account', permission: 'self.profile' }),
      expect.objectContaining({ href: '/admin/users', permission: 'users.read' }),
    ]);
  });

  it('shows no nav and no Sign out while signed out', () => {
    const shell = fakeShell();
    mountSessionControls(shell, { session: createSession(), navigate: vi.fn() });
    expect(shell.setNav).toHaveBeenLastCalledWith([]);
    expect(/** @type {HTMLElement} */ (shell.actions.querySelector('.app__signout')).hidden).toBe(true);
  });

  it('sets the nav after load, ignores touch, and Sign out logs out', async () => {
    const shell = fakeShell();
    const session = createSession();
    const api = { get: vi.fn(async () => ({ data: me() })), post: vi.fn(async () => ({ data: null })) };
    session.attach(api);
    const navigate = vi.fn();
    mountSessionControls(shell, { session, navigate });
    await session.load();
    expect(shell.setNav).toHaveBeenLastCalledWith(AUTH_NAV);
    const calls = shell.setNav.mock.calls.length;
    session.touch();
    expect(shell.setNav).toHaveBeenCalledTimes(calls);
    const button = /** @type {HTMLButtonElement} */ (shell.actions.querySelector('.app__signout'));
    expect(button.hidden).toBe(false);
    button.click();
    await flush();
    expect(api.post).toHaveBeenCalledWith('/auth/logout', undefined, { skipAuthHandler: true });
    expect(navigate).toHaveBeenCalledWith('/login?reason=signed-out');
    expect(shell.setNav).toHaveBeenLastCalledWith([]);
  });

  it('keeps the nav empty during a restricted sign-in step but offers Sign out', async () => {
    const shell = fakeShell();
    const session = createSession();
    session.attach({ get: vi.fn(async () => ({ data: me('password_change') })), post: vi.fn() });
    mountSessionControls(shell, { session, navigate: vi.fn() });
    await session.load();
    expect(shell.setNav).toHaveBeenLastCalledWith([]);
    expect(/** @type {HTMLElement} */ (shell.actions.querySelector('.app__signout')).hidden).toBe(false);
  });
});
