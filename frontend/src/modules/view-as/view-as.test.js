// @ts-check
import { describe, expect, it, vi } from 'vitest';
import { mountViewAsBanner, startViewAs } from './view-as.js';

const flush = () => new Promise((r) => setTimeout(r, 0));

describe('view as', () => {
  it('starts from a user id and reloads the app at the dashboard', async () => {
    const api = { post: vi.fn().mockResolvedValue({}), del: vi.fn() };
    const go = vi.fn();
    await startViewAs(api, '01ABC', go);
    expect(api.post).toHaveBeenCalledWith('/users/01ABC/view-as');
    expect(go).toHaveBeenCalledWith('/');
  });

  it('can open another page, such as a terminal-bound register', async () => {
    const api = { post: vi.fn().mockResolvedValue({}), del: vi.fn() };
    const go = vi.fn();
    await startViewAs(api, '01ABC', go, '/pos?terminal=01T');
    expect(go).toHaveBeenCalledWith('/pos?terminal=01T');
  });

  it('shows the read-only banner while viewing, and returns to the admin account', async () => {
    document.body.replaceChildren();
    const api = { post: vi.fn(), del: vi.fn().mockResolvedValue({}) };
    const go = vi.fn();
    const me = { user: { display_name: 'Cara Cashier' }, viewing_as: { expires_at: '2026-12-04T02:30:00Z' } };
    const stop = mountViewAsBanner({ session: { me: () => me, subscribe: () => () => {} }, api, go });

    const bar = /** @type {HTMLElement} */ (document.querySelector('.view-as-bar'));
    expect(bar.textContent).toContain('Viewing as Cara Cashier (read-only)');
    expect(document.documentElement.hasAttribute('data-view-as')).toBe(true);
    /** @type {HTMLButtonElement} */ (bar.querySelector('[data-view-as-stop]')).click();
    await flush();
    expect(api.del).toHaveBeenCalledWith('/auth/view-as');
    expect(go).toHaveBeenCalledWith('/people/employees');
    stop();
    expect(document.querySelector('.view-as-bar')).toBeNull();
  });

  it('shows nothing for a normal session', () => {
    document.body.replaceChildren();
    mountViewAsBanner({
      session: { me: () => ({ user: {} }), subscribe: () => () => {} },
      api: { post: vi.fn(), del: vi.fn() },
    });
    expect(document.querySelector('.view-as-bar')).toBeNull();
  });
});
