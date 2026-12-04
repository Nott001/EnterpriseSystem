import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import './app-shell.js';
import { NAVIGATED, emit } from '../core/events.js';

/** @returns {any} */
function mount() {
  const shell = document.createElement('app-shell');
  document.body.append(shell);
  return shell;
}

/**
 * @param {string} route
 * @param {string} label
 * @param {string} icon
 * @param {string | null} [permission]
 */
const entry = (route, label, icon, permission = null) => ({ route, label, icon, permission, group: 'x', order: 0 });

const key = (/** @type {string} */ name, shiftKey = false) =>
  new KeyboardEvent('keydown', { key: name, shiftKey, bubbles: true, cancelable: true });

describe('<app-shell>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    localStorage.clear();
    document.documentElement.removeAttribute('data-theme');
  });
  afterEach(() => {
    document.body.replaceChildren();
  });

  it('starts with a skip link to the focusable main landmark', () => {
    const shell = mount();
    const first = shell.querySelector('a, button');
    expect(first.classList.contains('skip-link')).toBe(true);
    expect(first.textContent).toBe('Skip to main content');
    expect(first.getAttribute('href')).toBe('#main');
    const main = shell.querySelector('main');
    expect(main.id).toBe('main');
    expect(main.getAttribute('tabindex')).toBe('-1');
    expect(shell.main).toBe(main);
  });

  it('moves focus to main when the skip link is activated', () => {
    const shell = mount();
    const skip = shell.querySelector('.skip-link');
    skip.addEventListener('click', (/** @type {Event} */ e) => e.preventDefault(), { once: false });
    skip.click();
    expect(document.activeElement).toBe(shell.main);
  });

  it('has header, primary navigation and main landmarks and the brand name', () => {
    const shell = mount();
    expect(shell.querySelector('header')).not.toBeNull();
    expect(shell.querySelector('nav[aria-label="Primary"]')).not.toBeNull();
    expect(shell.querySelector('.app__brand-text').textContent).toBe('OmniProduct');
  });

  it('starts with an empty nav and renders the groups given to setNav', () => {
    const shell = mount();
    expect(shell.querySelectorAll('.sidenav__item')).toHaveLength(0);
    shell.session = { hasPermission: () => true };
    shell.setNav([
      { group: 'Dashboard', items: [entry('/', 'Dashboard', 'i-dashboard')] },
      { group: 'Administration', items: [entry('/admin/users', 'Users', 'i-users')] },
    ]);
    const side = shell.querySelector('.app__side');
    const links = side.querySelectorAll('a.sidenav__item');
    expect(Array.from(links).map((a) => a.getAttribute('href'))).toEqual(['/', '/admin/users']);
    expect(links[1].querySelector('.sidenav__text').textContent).toBe('Users');
    expect(links[1].querySelector('use').getAttribute('href')).toBe('/icons.svg#i-users');
  });

  it('exposes each group as a list named by its visible group label, in the sidebar and the drawer', () => {
    const shell = mount();
    shell.session = { hasPermission: () => true };
    shell.setNav([
      { group: 'Dashboard', items: [entry('/', 'Dashboard', 'i-dashboard')] },
      { group: 'Administration', items: [entry('/admin/users', 'Users', 'i-users')] },
    ]);
    for (const nav of shell.querySelectorAll('nav[aria-label="Primary"]')) {
      const lists = nav.querySelectorAll('ul.sidenav');
      expect(lists).toHaveLength(2);
      const names = Array.from(lists).map((ul) => {
        const label = shell.querySelector(`#${CSS.escape(ul.getAttribute('aria-labelledby'))}`);
        expect(label.classList.contains('sidenav__label')).toBe(true);
        return label.textContent;
      });
      expect(names).toEqual(['Dashboard', 'Administration']);
    }
    const ids = Array.from(shell.querySelectorAll('[id]')).map((el) => el.id);
    expect(new Set(ids).size).toBe(ids.length);
  });

  it('leaves out entries the session does not permit, and groups left empty', () => {
    const shell = mount();
    shell.setNav([
      { group: 'Dashboard', items: [entry('/', 'Dashboard', 'i-dashboard', 'dashboard.view')] },
      { group: 'People', items: [entry('/employees', 'Employees', 'i-users', null)] },
    ]);
    // The stub session grants nothing, so only the ungated entry and its group remain.
    const side = shell.querySelector('.app__side');
    expect(Array.from(side.querySelectorAll('a.sidenav__item')).map((a) => a.getAttribute('href'))).toEqual([
      '/employees',
    ]);
    expect(Array.from(side.querySelectorAll('.sidenav__label')).map((l) => l.textContent)).toEqual(['People']);
  });

  it('shows permission-gated nav items when the session grants them', () => {
    const shell = mount();
    shell.session = { hasPermission: (/** @type {string} */ code) => code === 'payroll.read' };
    shell.setNav([{ group: 'Payroll', items: [entry('/payroll', 'Payroll', 'i-wallet', 'payroll.read')] }]);
    expect(shell.querySelectorAll('.app__side a.sidenav__item')).toHaveLength(1);
  });

  it('moves aria-current with each navigation and marks the section of a sub-page', () => {
    history.replaceState(null, '', '/');
    const shell = mount();
    shell.setNav([
      { group: 'Dashboard', items: [entry('/', 'Dashboard', 'i-dashboard', null)] },
      {
        group: 'Administration',
        items: [
          entry('/admin/users', 'Users', 'i-users', null),
          entry('/admin/settings', 'Settings', 'i-settings', null),
        ],
      },
    ]);
    const current = () =>
      Array.from(shell.querySelectorAll('.app__side [aria-current="page"]')).map((a) => a.getAttribute('href'));
    expect(current()).toEqual(['/']);

    history.pushState(null, '', '/admin/users/01JD5Z8Q3N4M6P7R8S9T0V1W2X');
    emit(window, NAVIGATED, { path: location.pathname });
    expect(current()).toEqual(['/admin/users']);

    history.pushState(null, '', '/admin/settings');
    emit(window, NAVIGATED, { path: location.pathname });
    expect(current()).toEqual(['/admin/settings']);

    history.pushState(null, '', '/admin/usersx');
    emit(window, NAVIGATED, { path: location.pathname });
    expect(current()).toEqual([]);
    history.replaceState(null, '', '/');
  });

  it('marks the current page with aria-current', () => {
    history.replaceState(null, '', '/admin/users');
    const shell = mount();
    shell.setNav([
      { group: 'Dashboard', items: [entry('/', 'Dashboard', 'i-dashboard', null)] },
      { group: 'Administration', items: [entry('/admin/users', 'Users', 'i-users', null)] },
    ]);
    const current = shell.querySelectorAll('.app__side [aria-current="page"]');
    expect(current).toHaveLength(1);
    expect(current[0].getAttribute('href')).toBe('/admin/users');
    history.replaceState(null, '', '/');
  });

  describe('phone drawer', () => {
    it('menu button controls the drawer and toggles aria-expanded', () => {
      const shell = mount();
      const menu = shell.querySelector('.app__menu');
      const drawer = shell.querySelector('dialog.app__drawer');
      expect(menu.getAttribute('aria-controls')).toBe(drawer.id);
      expect(menu.getAttribute('aria-expanded')).toBe('false');
      expect(menu.getAttribute('aria-label')).toBe('Open menu');
      menu.click();
      expect(drawer.open).toBe(true);
      expect(menu.getAttribute('aria-expanded')).toBe('true');
    });

    it('moves focus into the drawer and traps Tab inside it', () => {
      const shell = mount();
      shell.setNav([{ group: 'People', items: [entry('/employees', 'Employees', 'i-users')] }]);
      const menu = shell.querySelector('.app__menu');
      menu.focus();
      menu.click();
      const drawer = shell.querySelector('dialog.app__drawer');
      expect(drawer.contains(document.activeElement)).toBe(true);
      const focusables = Array.from(drawer.querySelectorAll('a[href], button'));
      const last = /** @type {HTMLElement} */ (focusables[focusables.length - 1]);
      last.focus();
      last.dispatchEvent(key('Tab'));
      expect(document.activeElement).toBe(focusables[0]);
      /** @type {HTMLElement} */ (focusables[0]).dispatchEvent(key('Tab', true));
      expect(document.activeElement).toBe(last);
    });

    it('closes on Esc and returns focus to the menu button', () => {
      const shell = mount();
      const menu = shell.querySelector('.app__menu');
      menu.focus();
      menu.click();
      const drawer = shell.querySelector('dialog.app__drawer');
      /** @type {HTMLElement} */ (document.activeElement).dispatchEvent(key('Escape'));
      expect(drawer.open).toBe(false);
      expect(menu.getAttribute('aria-expanded')).toBe('false');
      expect(document.activeElement).toBe(menu);
    });

    it('closes from its Close button and when a nav link is chosen', () => {
      const shell = mount();
      shell.setNav([{ group: 'People', items: [entry('/employees', 'Employees', 'i-users')] }]);
      const menu = shell.querySelector('.app__menu');
      const drawer = shell.querySelector('dialog.app__drawer');
      menu.click();
      drawer.querySelector('[data-drawer-close]').click();
      expect(drawer.open).toBe(false);
      menu.click();
      const link = drawer.querySelector('a.sidenav__item');
      link.addEventListener('click', (/** @type {Event} */ e) => e.preventDefault());
      link.click();
      expect(drawer.open).toBe(false);
    });

    it('closes when the scrim (the dialog backdrop) is clicked', () => {
      const shell = mount();
      const drawer = shell.querySelector('dialog.app__drawer');
      shell.querySelector('.app__menu').click();
      drawer.dispatchEvent(new MouseEvent('click', { bubbles: true, clientX: 5000, clientY: 5 }));
      expect(drawer.open).toBe(false);
    });
  });

  describe('theme toggle', () => {
    it('offers Light, Dark and System with aria-pressed, System by default', () => {
      const shell = mount();
      const group = shell.querySelector('.app__top [role="group"][aria-label="Color theme"]');
      const buttons = group.querySelectorAll('button');
      expect(Array.from(buttons).map((b) => b.textContent.trim())).toEqual(['Light', 'Dark', 'System']);
      expect(group.querySelector('[data-theme-set="system"]').getAttribute('aria-pressed')).toBe('true');
      expect(group.querySelector('[data-theme-set="light"]').getAttribute('aria-pressed')).toBe('false');
    });

    it('writes localStorage.theme and data-theme, and syncs every toggle', () => {
      const shell = mount();
      shell.querySelector('.app__top [data-theme-set="dark"]').click();
      expect(localStorage.getItem('theme')).toBe('dark');
      expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
      for (const b of shell.querySelectorAll('[data-theme-set="dark"]')) {
        expect(b.getAttribute('aria-pressed')).toBe('true');
      }
      shell.querySelector('.app__top [data-theme-set="light"]').click();
      expect(localStorage.getItem('theme')).toBe('light');
      expect(document.documentElement.getAttribute('data-theme')).toBe('light');
    });

    it('System follows the OS preference', () => {
      const matchMedia = vi.spyOn(window, 'matchMedia').mockImplementation(
        (query) =>
          /** @type {any} */ ({
            matches: query.includes('dark'),
            media: query,
            addEventListener() {},
            removeEventListener() {},
          }),
      );
      const shell = mount();
      shell.querySelector('.app__top [data-theme-set="system"]').click();
      expect(localStorage.getItem('theme')).toBe('system');
      expect(document.documentElement.getAttribute('data-theme')).toBe('dark');
      matchMedia.mockRestore();
    });

    it('reads the saved choice on start', () => {
      localStorage.setItem('theme', 'dark');
      const shell = mount();
      expect(shell.querySelector('.app__top [data-theme-set="dark"]').getAttribute('aria-pressed')).toBe('true');
    });
  });

  describe('user menu', () => {
    /** @param {any} shell */
    const parts = (shell) => ({
      wrap: shell.querySelector('[data-user-menu]'),
      button: shell.querySelector('.user-menu__btn'),
      menu: shell.querySelector('[role="menu"]'),
    });

    it('is hidden while signed out', () => {
      const shell = mount();
      expect(parts(shell).wrap.hidden).toBe(true);
    });

    it('shows initials and the name, and controls a menu with My account and Sign out', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const { wrap, button, menu } = parts(shell);
      expect(wrap.hidden).toBe(false);
      expect(button.querySelector('.avatar').textContent.trim()).toBe('AC');
      expect(button.querySelector('.avatar').getAttribute('aria-hidden')).toBe('true');
      expect(button.querySelector('.user-menu__name').textContent).toBe('Ana Cruz');
      expect(button.getAttribute('aria-haspopup')).toBe('menu');
      expect(button.getAttribute('aria-controls')).toBe(menu.id);
      expect(button.getAttribute('aria-expanded')).toBe('false');
      expect(menu.hidden).toBe(true);
      const items = menu.querySelectorAll('[role="menuitem"]');
      expect(Array.from(items).map((i) => i.textContent.trim())).toEqual(['My account', 'Sign out']);
      expect(items[0].getAttribute('href')).toBe('/account');
    });

    it('shows the profile picture in the avatar when given one, and initials again without it (ADR 043)', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true, avatar: '/api/v1/me/avatar?size=96&v=1' });
      const avatar = parts(shell).button.querySelector('.avatar');
      const img = avatar.querySelector('img');
      expect(img.getAttribute('src')).toBe('/api/v1/me/avatar?size=96&v=1');
      expect(img.getAttribute('alt')).toBe('');
      img.dispatchEvent(new Event('error'));
      expect(avatar.querySelector('img')).toBeNull();
      expect(avatar.textContent.trim()).toBe('AC');

      shell.setUser({ name: 'Ana Cruz', account: true, avatar: '/api/v1/me/avatar?size=96&v=2' });
      shell.setUser({ name: 'Ana Cruz', account: true });
      expect(avatar.querySelector('img')).toBeNull();
      expect(avatar.textContent.trim()).toBe('AC');
    });

    it('offers only Sign out during a restricted sign-in step', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: false });
      const items = parts(shell).menu.querySelectorAll('[role="menuitem"]:not([hidden])');
      expect(Array.from(items).map((i) => i.textContent.trim())).toEqual(['Sign out']);
    });

    it('opens on click with focus on the first item; arrows, Home and End move focus', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const { button, menu } = parts(shell);
      button.focus();
      button.click();
      expect(menu.hidden).toBe(false);
      expect(button.getAttribute('aria-expanded')).toBe('true');
      const items = Array.from(menu.querySelectorAll('[role="menuitem"]'));
      expect(document.activeElement).toBe(items[0]);
      items[0].dispatchEvent(key('ArrowDown'));
      expect(document.activeElement).toBe(items[1]);
      items[1].dispatchEvent(key('ArrowDown'));
      expect(document.activeElement).toBe(items[0]);
      items[0].dispatchEvent(key('ArrowUp'));
      expect(document.activeElement).toBe(items[1]);
      items[1].dispatchEvent(key('Home'));
      expect(document.activeElement).toBe(items[0]);
      items[0].dispatchEvent(key('End'));
      expect(document.activeElement).toBe(items[1]);
    });

    it('ArrowDown on the button opens the menu', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const { button, menu } = parts(shell);
      button.focus();
      button.dispatchEvent(key('ArrowDown'));
      expect(menu.hidden).toBe(false);
      expect(document.activeElement).toBe(menu.querySelector('[role="menuitem"]'));
    });

    it('Esc closes it and returns focus to the button', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const { button, menu } = parts(shell);
      button.click();
      /** @type {HTMLElement} */ (document.activeElement).dispatchEvent(key('Escape'));
      expect(menu.hidden).toBe(true);
      expect(button.getAttribute('aria-expanded')).toBe('false');
      expect(document.activeElement).toBe(button);
    });

    it('closes on a click outside and on Tab', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const { button, menu } = parts(shell);
      button.click();
      shell.main.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }));
      expect(menu.hidden).toBe(true);
      button.click();
      /** @type {HTMLElement} */ (document.activeElement).dispatchEvent(key('Tab'));
      expect(menu.hidden).toBe(true);
    });

    it('Sign out closes the menu and fires app-sign-out', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const onSignOut = vi.fn();
      shell.addEventListener('app-sign-out', onSignOut);
      const { button, menu } = parts(shell);
      button.click();
      menu.querySelector('[data-menu-signout]').click();
      expect(onSignOut).toHaveBeenCalledTimes(1);
      expect(menu.hidden).toBe(true);
    });

    it('choosing My account closes the menu', () => {
      const shell = mount();
      shell.setUser({ name: 'Ana Cruz', account: true });
      const { button, menu } = parts(shell);
      button.click();
      const link = menu.querySelector('[data-menu-account]');
      link.addEventListener('click', (/** @type {Event} */ e) => e.preventDefault());
      link.click();
      expect(menu.hidden).toBe(true);
    });
  });

  describe('environment badge', () => {
    it('is hidden without an environment', () => {
      const shell = mount();
      expect(shell.querySelector('[data-env]').hidden).toBe(true);
    });

    it('is a neutral tag for LOCAL and STAGING', () => {
      const shell = mount();
      for (const env of ['LOCAL', 'STAGING']) {
        shell.setEnvironment(env);
        const badge = shell.querySelector('[data-env]');
        expect(badge.hidden).toBe(false);
        expect(badge.textContent.trim()).toContain(env);
        expect(badge.classList.contains('tag--gray')).toBe(true);
      }
    });

    it('is a danger tag with a warning icon and text for PRODUCTION', () => {
      const shell = mount();
      shell.setEnvironment('PRODUCTION');
      const badge = shell.querySelector('[data-env]');
      expect(badge.classList.contains('tag--red')).toBe(true);
      expect(badge.textContent.trim()).toContain('PRODUCTION');
      expect(badge.querySelector('use').getAttribute('href')).toBe('/icons.svg#i-alert');
      expect(badge.querySelector('.visually-hidden').textContent).toContain('Environment');
    });
  });

  describe('session timer', () => {
    afterEach(() => {
      vi.useRealTimers();
    });

    it('the session timer counts down', () => {
      vi.useFakeTimers();
      vi.setSystemTime(new Date('2026-11-30T00:00:00Z'));
      const shell = mount();
      const deadline = Date.now() + 15 * 60_000;
      shell.setUser({ name: 'Ana Cruz', account: true });
      shell.setExpiry(() => deadline);
      const timer = shell.querySelector('[role="timer"]');
      expect(timer.getAttribute('aria-live')).toBe('off');
      expect(timer.hidden).toBe(false);
      const value = () => timer.querySelector('[data-timer-value]').textContent;
      expect(value()).toBe('15:00');
      vi.advanceTimersByTime(1000);
      expect(value()).toBe('14:59');
      vi.advanceTimersByTime(59_000);
      expect(value()).toBe('14:00');
      vi.advanceTimersByTime(20 * 60_000);
      expect(value()).toBe('00:00');
    });

    it('follows a deadline that moves (activity restarts the idle clock)', () => {
      vi.useFakeTimers();
      vi.setSystemTime(new Date('2026-11-30T00:00:00Z'));
      const shell = mount();
      let deadline = Date.now() + 60_000;
      shell.setUser({ name: 'Ana Cruz', account: true });
      shell.setExpiry(() => deadline);
      vi.advanceTimersByTime(30_000);
      expect(shell.querySelector('[data-timer-value]').textContent).toBe('00:30');
      deadline = Date.now() + 15 * 60_000;
      vi.advanceTimersByTime(1000);
      expect(shell.querySelector('[data-timer-value]').textContent).toBe('14:59');
    });

    it('is hidden while signed out or without a deadline, and stops ticking', () => {
      vi.useFakeTimers();
      const shell = mount();
      const getter = vi.fn(() => null);
      shell.setUser({ name: 'Ana Cruz', account: true });
      shell.setExpiry(getter);
      expect(shell.querySelector('[role="timer"]').hidden).toBe(true);
      shell.setUser(null);
      getter.mockClear();
      vi.advanceTimersByTime(5000);
      expect(getter).not.toHaveBeenCalled();
    });
  });
});
