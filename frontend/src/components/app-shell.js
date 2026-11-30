// @ts-check
/**
 * <app-shell>: the responsive application frame (ADR 009).
 *
 * - Skip link "Skip to main content" first in the Tab order, then the brand, the top bar
 *   (`header`), the primary navigation (`nav aria-label="Primary"`) and
 *   `<main id="main" tabindex="-1">`, exposed as `shell.main` for the router's outlet.
 * - Below 720px: a 56px top bar with a menu button; the navigation opens in a modal
 *   `<dialog>` drawer (focus trapped; Esc, the Close button, a scrim tap or choosing a link
 *   closes it; focus returns to the menu button). The theme toggle sits in the drawer there.
 * - 720–1279px: a 64px icon rail whose labels show on hover and keyboard focus.
 *   From 1280px: the 248px sidebar and a 68px top bar. (Layout lives in components.css.)
 * - Theme toggle: Light / Dark / System (`aria-pressed`), stored in `localStorage.theme`
 *   and applied as `data-theme` on `<html>`, as public/theme-boot.js does before first paint.
 * - The nav starts empty; later specs call `shell.setNav(items)`. Items with a
 *   `permission` show only when the session grants it.
 */
import { html } from '../core/html.js';
import { trapFocus } from '../core/a11y.js';
import { session as defaultSession } from '../core/session.js';

/**
 * @typedef {object} NavItem
 * @property {string} href
 * @property {string} label
 * @property {string} icon Sprite id in /icons.svg, e.g. `i-users`.
 * @property {string | null} [permission] Permission code required to see the item.
 */

/** @typedef {'light' | 'dark' | 'system'} ThemeChoice */

const THEMES = /** @type {const} */ ([
  { value: 'light', label: 'Light', icon: 'i-sun' },
  { value: 'dark', label: 'Dark', icon: 'i-moon' },
  { value: 'system', label: 'System', icon: 'i-monitor' },
]);
const DARK_QUERY = '(prefers-color-scheme: dark)';
let shellCount = 0;

/** @returns {ThemeChoice} */
function savedTheme() {
  try {
    const value = localStorage.getItem('theme');
    return value === 'light' || value === 'dark' ? value : 'system';
  } catch {
    return 'system';
  }
}

/** @param {ThemeChoice} choice */
function applyTheme(choice) {
  const dark = choice === 'dark' || (choice === 'system' && window.matchMedia(DARK_QUERY).matches);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
}

/** @param {string} id */
function icon(id) {
  return html`<svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#${id}"></use></svg>`;
}

function themeToggle() {
  return html`<div class="seg" role="group" aria-label="Color theme">
    ${THEMES.map(
      (t) =>
        html`<button type="button" class="seg__btn" data-theme-set="${t.value}" aria-pressed="false" title="${t.label}">
          ${icon(t.icon)}<span class="visually-hidden">${t.label}</span>
        </button>`,
    )}
  </div>`;
}

export class AppShell extends HTMLElement {
  /** Session used to filter nav items by permission (the core stub by default). */
  session = /** @type {{ hasPermission: (code: string) => boolean }} */ (defaultSession);

  /** @type {HTMLElement | null} */
  #main = null;
  /** @type {HTMLDialogElement | null} */
  #drawer = null;
  /** @type {HTMLButtonElement | null} */
  #menu = null;
  /** @type {NavItem[]} */
  #items = [];
  /** @type {(() => void) | null} */
  #releaseTrap = null;
  /** @type {MediaQueryList | null} */
  #darkQuery = null;
  #onSchemeChange = () => {
    if (savedTheme() === 'system') applyTheme('system');
  };

  connectedCallback() {
    this.#build();
    this.#darkQuery = window.matchMedia(DARK_QUERY);
    this.#darkQuery.addEventListener?.('change', this.#onSchemeChange);
  }

  disconnectedCallback() {
    this.#darkQuery?.removeEventListener?.('change', this.#onSchemeChange);
    this.#darkQuery = null;
  }

  /** The `<main id="main">` element pages render into (the router's outlet). */
  get main() {
    this.#build();
    return /** @type {HTMLElement} */ (this.#main);
  }

  /**
   * Replaces the primary navigation.
   * @param {NavItem[]} items
   */
  setNav(items) {
    this.#items = [...items];
    this.#renderNav();
  }

  #build() {
    if (this.#main) return;
    const n = ++shellCount;
    const drawerId = `app-drawer-${n}`;
    const appName = import.meta.env.VITE_APP_NAME || 'ERP-lite';
    const brand = (/** @type {string} */ extra) =>
      html`<a class="${`app__brand ${extra}`.trim()}" href="/">
        <span class="app__brand-mark">${icon('i-grid')}</span><span class="app__brand-text">${appName}</span>
      </a>`;

    const fragment = html`<a class="skip-link" href="#main">Skip to main content</a>
      <div class="app">
        ${brand('')}
        <header class="app__top">
          <div class="app__top-actions">
            <div class="hide-below-md">${themeToggle()}</div>
            <button
              type="button"
              class="btn btn--ghost btn--icon app__menu"
              aria-label="Open menu"
              aria-expanded="false"
              aria-controls="${drawerId}"
            >
              ${icon('i-menu')}
            </button>
          </div>
        </header>
        <nav class="app__side" aria-label="Primary"><ul class="sidenav" data-nav></ul></nav>
        <main id="main" class="app__main" tabindex="-1"></main>
      </div>
      <dialog class="app__drawer" id="${drawerId}" aria-label="Menu">
        <div class="app__drawer-head">
          ${brand('app__drawer-brand')}
          <button type="button" class="btn btn--ghost btn--icon" aria-label="Close menu" data-drawer-close>
            ${icon('i-x')}
          </button>
        </div>
        <nav aria-label="Primary"><ul class="sidenav" data-nav></ul></nav>
        ${themeToggle()}
      </dialog>`;

    this.#main = /** @type {HTMLElement} */ (fragment.querySelector('main'));
    this.#drawer = /** @type {HTMLDialogElement} */ (fragment.querySelector('dialog'));
    this.#menu = /** @type {HTMLButtonElement} */ (fragment.querySelector('.app__menu'));
    this.replaceChildren(fragment);

    this.querySelector('.skip-link')?.addEventListener('click', (event) => {
      event.preventDefault();
      this.#main?.focus();
    });
    this.#menu.addEventListener('click', () => this.openDrawer());
    this.#wireDrawer(this.#drawer);
    this.addEventListener('click', (event) => {
      const button = event.target instanceof Element ? event.target.closest('[data-theme-set]') : null;
      if (button) this.#setTheme(/** @type {ThemeChoice} */ (button.getAttribute('data-theme-set')));
    });
    this.#syncThemeButtons(savedTheme());
    this.#renderNav();
  }

  /** @param {HTMLDialogElement} drawer */
  #wireDrawer(drawer) {
    drawer.querySelector('[data-drawer-close]')?.addEventListener('click', () => this.closeDrawer());
    drawer.addEventListener('cancel', (event) => {
      event.preventDefault();
      this.closeDrawer();
    });
    drawer.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      this.closeDrawer();
    });
    drawer.addEventListener('click', (event) => {
      // A click on the dialog element itself outside its box is a tap on the scrim (::backdrop).
      if (event.target === drawer) {
        const box = drawer.getBoundingClientRect();
        const inside =
          event.clientX >= box.left &&
          event.clientX <= box.right &&
          event.clientY >= box.top &&
          event.clientY <= box.bottom;
        if (!inside || (box.width === 0 && box.height === 0)) this.closeDrawer();
        return;
      }
      // Choosing a destination closes the drawer; the router handles the navigation.
      if (event.target instanceof Element && event.target.closest('a[href]')) this.closeDrawer();
    });
    drawer.addEventListener('close', () => this.#afterClose());
  }

  /** Opens the phone navigation drawer. */
  openDrawer() {
    const drawer = this.#drawer;
    if (!drawer || drawer.open) return;
    drawer.showModal();
    this.#menu?.setAttribute('aria-expanded', 'true');
    this.#releaseTrap = trapFocus(drawer);
    /** @type {HTMLElement | null} */ (drawer.querySelector('[data-drawer-close]'))?.focus();
  }

  /** Closes the drawer; focus returns to the menu button. */
  closeDrawer() {
    if (this.#drawer?.open) this.#drawer.close();
    this.#afterClose();
  }

  // Runs on closeDrawer() and on the dialog's (asynchronous) `close` event; only the first counts.
  #afterClose() {
    const release = this.#releaseTrap;
    if (!release) return;
    this.#releaseTrap = null;
    this.#menu?.setAttribute('aria-expanded', 'false');
    release();
    this.#menu?.focus();
  }

  /** @param {ThemeChoice} choice */
  #setTheme(choice) {
    try {
      localStorage.setItem('theme', choice);
    } catch {
      // Storage blocked: the choice still applies for this page view.
    }
    applyTheme(choice);
    this.#syncThemeButtons(choice);
  }

  /** @param {ThemeChoice} choice */
  #syncThemeButtons(choice) {
    for (const button of this.querySelectorAll('[data-theme-set]')) {
      button.setAttribute('aria-pressed', String(button.getAttribute('data-theme-set') === choice));
    }
  }

  #renderNav() {
    const visible = this.#items.filter((item) => !item.permission || this.session.hasPermission(item.permission));
    for (const list of this.querySelectorAll('[data-nav]')) {
      list.replaceChildren(
        html`${visible.map(
          (item) =>
            html`<li>
              <a class="sidenav__item" href="${item.href}"
                >${icon(item.icon)}<span class="sidenav__text">${item.label}</span></a
              >
            </li>`,
        )}`,
      );
      for (const link of list.querySelectorAll('a')) {
        if (link.getAttribute('href') === location.pathname) link.setAttribute('aria-current', 'page');
      }
    }
  }
}

if (!customElements.get('app-shell')) customElements.define('app-shell', AppShell);
