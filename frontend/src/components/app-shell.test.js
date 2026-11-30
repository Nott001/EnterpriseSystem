import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import './app-shell.js';

/** @returns {any} */
function mount() {
  const shell = document.createElement('app-shell');
  document.body.append(shell);
  return shell;
}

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
    expect(shell.querySelector('.app__brand-text').textContent).toBe('ERP-lite');
  });

  it('starts with an empty nav list and renders items given to setNav', () => {
    const shell = mount();
    expect(shell.querySelectorAll('.sidenav__item')).toHaveLength(0);
    shell.setNav([
      { href: '/employees', label: 'Employees', icon: 'i-users', permission: null },
      { href: '/payroll', label: 'Payroll', icon: 'i-wallet', permission: 'payroll.read' },
    ]);
    const side = shell.querySelector('.app__side');
    const links = side.querySelectorAll('a.sidenav__item');
    // The stub session grants nothing, so the permission-gated item is left out.
    expect(links).toHaveLength(1);
    expect(links[0].getAttribute('href')).toBe('/employees');
    expect(links[0].querySelector('.sidenav__text').textContent).toBe('Employees');
    expect(links[0].querySelector('use').getAttribute('href')).toBe('/icons.svg#i-users');
  });

  it('shows permission-gated nav items when the session grants them', () => {
    const shell = mount();
    shell.session = { hasPermission: (/** @type {string} */ code) => code === 'payroll.read' };
    shell.setNav([{ href: '/payroll', label: 'Payroll', icon: 'i-wallet', permission: 'payroll.read' }]);
    expect(shell.querySelectorAll('.app__side a.sidenav__item')).toHaveLength(1);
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
      shell.setNav([{ href: '/employees', label: 'Employees', icon: 'i-users' }]);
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
      shell.setNav([{ href: '/employees', label: 'Employees', icon: 'i-users' }]);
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
});
