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
 * - Navigation (spec 06): `setNav(groups)` takes `navRegistry.groups(session)`. Each group is a
 *   `<ul>` named by its label (`aria-labelledby`); entries with a `permission` the session lacks
 *   and groups left empty are dropped. The labels show in the drawer and the full sidebar; on
 *   the icon rail they are visually hidden but still name the lists. `aria-current="page"` marks
 *   the entry for the current path.
 * - Top bar (spec 06):
 *   - environment badge `setEnvironment(text)`: a neutral tag for LOCAL / STAGING, a danger tag
 *     with a warning icon for PRODUCTION; the text always says which;
 *   - session timer `setExpiry(() => ms | null)`: `mm:ss` left, `role="timer"`, `aria-live="off"`
 *     (core/idle.js announces the 60-second warning); ticks each second while the page is visible
 *     and a user is set; hidden below 720px;
 *   - user menu `setUser({ name, account } | null)`: a menu button (avatar initials; the name
 *     shows from 1280px and is always its accessible name) opening My account (when `account`)
 *     and Sign out. Arrow keys, Home and End move between items; Esc closes it and returns focus;
 *     Tab or a click elsewhere closes it. Sign out fires a bubbling `app-sign-out` event.
 */
import { html } from '../core/html.js';
import { trapFocus } from '../core/a11y.js';
import { NAVIGATED } from '../core/events.js';
import { session as defaultSession } from '../core/session.js';

/** @typedef {import('../core/nav-registry.js').NavEntry} NavEntry */
/**
 * A nav group as `navRegistry.groups()` returns it (the shell reads only these fields).
 * @typedef {{ group: string, items: Array<Pick<NavEntry, 'label' | 'icon' | 'route'> & { permission?: string | null }> }} NavGroupInput
 */
/** @typedef {{ name: string, account: boolean, avatar?: string | null }} ShellUser `avatar`: the profile picture URL (ADR 043). */

/** @typedef {'light' | 'dark' | 'system'} ThemeChoice */

const THEMES = /** @type {const} */ ([
  { value: 'light', label: 'Light', icon: 'i-sun' },
  { value: 'dark', label: 'Dark', icon: 'i-moon' },
  { value: 'system', label: 'System', icon: 'i-monitor' },
]);
const DARK_QUERY = '(prefers-color-scheme: dark)';
const PRODUCTION = 'PRODUCTION';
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

/** The OmniProduct star, shown on its own where the wordmark does not fit (icon rail, narrow phones). */
function brandStar() {
  return html`<svg class="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <path d="M12 2.5Q13.4 10.6 21.5 12Q13.4 13.4 12 21.5Q10.6 13.4 2.5 12Q10.6 10.6 12 2.5Z" fill="currentColor" />
  </svg>`;
}

/** @param {string} name */
export function initials(name) {
  const words = name.trim().split(/\s+/).filter(Boolean);
  const letters = words.length > 1 ? [words[0], words[words.length - 1]] : words;
  return (
    letters
      .map((w) => Array.from(w)[0] ?? '')
      .join('')
      .toUpperCase() || '?'
  );
}

/** @param {number} ms */
export function formatRemaining(ms) {
  const total = Math.max(0, Math.floor(ms / 1000));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const sec = String(total % 60).padStart(2, '0');
  return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${String(m).padStart(2, '0')}:${sec}`;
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
  /** @type {NavGroupInput[]} */
  #groups = [];
  #id = 0;
  /** @type {ShellUser | null} */
  #user = null;
  /** @type {(() => number | null) | null} */
  #expiry = null;
  /** @type {ReturnType<typeof setInterval> | null} */
  #tick = null;
  #onVisibility = () => this.#syncTimer();
  /** @param {Event} event */
  #onOutside = (event) => {
    const wrap = this.querySelector('[data-user-menu]');
    if (event.target instanceof Node && wrap?.contains(event.target)) return;
    this.#closeMenu(false);
  };
  /** @type {(() => void) | null} */
  #releaseTrap = null;
  /** @type {MediaQueryList | null} */
  #darkQuery = null;
  #onSchemeChange = () => {
    if (savedTheme() === 'system') applyTheme('system');
  };
  /** Deepens the header's shadow once the page has scrolled (header separation). */
  #onScroll = () => {
    document.documentElement.toggleAttribute('data-scrolled', window.scrollY > 4);
  };

  connectedCallback() {
    this.#build();
    this.#darkQuery = window.matchMedia(DARK_QUERY);
    this.#darkQuery.addEventListener?.('change', this.#onSchemeChange);
    document.addEventListener('visibilitychange', this.#onVisibility);
    window.addEventListener('scroll', this.#onScroll, { passive: true });
    window.addEventListener(NAVIGATED, this.#markCurrent);
    this.#onScroll();
    this.#syncTimer();
  }

  disconnectedCallback() {
    this.#darkQuery?.removeEventListener?.('change', this.#onSchemeChange);
    this.#darkQuery = null;
    document.removeEventListener('visibilitychange', this.#onVisibility);
    window.removeEventListener('scroll', this.#onScroll);
    window.removeEventListener(NAVIGATED, this.#markCurrent);
    document.documentElement.removeAttribute('data-scrolled');
    document.removeEventListener('pointerdown', this.#onOutside, true);
    this.#stopTick();
  }

  /** The `<main id="main">` element pages render into (the router's outlet). */
  get main() {
    this.#build();
    return /** @type {HTMLElement} */ (this.#main);
  }

  /**
   * Replaces the primary navigation.
   * @param {NavGroupInput[]} groups `navRegistry.groups(session)`.
   */
  setNav(groups) {
    this.#groups = groups.map((g) => ({ group: g.group, items: [...g.items] }));
    this.#renderNav();
  }

  /**
   * Shows the user menu for a signed-in user (null hides it).
   * @param {ShellUser | null} user `account`: offer "My account" (false during a sign-in step).
   */
  setUser(user) {
    this.#build();
    this.#user = user;
    const wrap = /** @type {HTMLElement} */ (this.querySelector('[data-user-menu]'));
    if (!user) this.#closeMenu(false);
    wrap.hidden = !user;
    if (user) {
      const avatar = /** @type {HTMLElement} */ (wrap.querySelector('.avatar'));
      const letters = initials(user.name);
      if (user.avatar) {
        // A picture that fails to load (removed, or refused while viewing as someone) falls back to initials.
        const img = document.createElement('img');
        img.className = 'avatar__img';
        img.alt = '';
        img.addEventListener('error', () => avatar.replaceChildren(letters), { once: true });
        img.src = user.avatar;
        avatar.replaceChildren(img);
      } else {
        avatar.textContent = letters;
      }
      /** @type {HTMLElement} */ (wrap.querySelector('.user-menu__name')).textContent = user.name;
      /** @type {HTMLElement} */ (wrap.querySelector('[data-menu-account]')).hidden = !user.account;
    }
    this.#syncTimer();
  }

  /**
   * Sets the environment badge text (LOCAL, STAGING, PRODUCTION…); empty hides it.
   * @param {string | null | undefined} environment
   */
  setEnvironment(environment) {
    this.#build();
    const badge = /** @type {HTMLElement} */ (this.querySelector('[data-env]'));
    const text = (environment ?? '').trim().toUpperCase();
    badge.hidden = text === '';
    const production = text === PRODUCTION;
    badge.classList.toggle('tag--red', production);
    badge.classList.toggle('tag--gray', !production);
    /** @type {HTMLElement} */ (badge.querySelector('[data-env-icon]')).hidden = !production;
    /** @type {HTMLElement} */ (badge.querySelector('[data-env-text]')).textContent = text;
  }

  /**
   * Feeds the session timer: a function returning the session's end (ms since epoch) or null.
   * @param {(() => number | null) | null} getter
   */
  setExpiry(getter) {
    this.#build();
    this.#expiry = getter;
    this.#syncTimer();
  }

  #build() {
    if (this.#main) return;
    const n = ++shellCount;
    const drawerId = `app-drawer-${n}`;
    const menuId = `app-user-menu-${n}`;
    this.#id = n;
    const appName = import.meta.env.VITE_APP_NAME || 'OmniProduct';
    const brand = (/** @type {string} */ extra) =>
      html`<a class="${`app__brand ${extra}`.trim()}" href="/">
        <span class="app__brand-mark">${brandStar()}</span
        ><span class="app__brand-text"
          ><span class="brand-logo" aria-hidden="true"></span><span class="visually-hidden">${appName}</span></span
        >
      </a>`;

    const fragment = html`<a class="skip-link" href="#main">Skip to main content</a>
      <div class="app">
        ${brand('')}
        <header class="app__top">
          <div class="app__top-actions">
            <span class="tag tag--gray app__env" data-env hidden>
              <svg class="i i--sm" aria-hidden="true" focusable="false" data-env-icon hidden>
                <use href="/icons.svg#i-alert"></use></svg
              ><span class="visually-hidden">Environment: </span><span data-env-text></span>
            </span>
            <span class="app__timer hide-below-md" role="timer" aria-live="off" data-timer hidden>
              ${icon('i-clock')}<span class="visually-hidden">Session time left: </span><span data-timer-value></span>
            </span>
            <div class="hide-below-md">${themeToggle()}</div>
            <div class="user-menu" data-user-menu hidden>
              <button
                type="button"
                class="btn btn--ghost user-menu__btn"
                aria-haspopup="menu"
                aria-expanded="false"
                aria-controls="${menuId}"
              >
                <span class="avatar" aria-hidden="true"></span><span class="user-menu__name"></span
                ><svg class="i i--sm user-menu__chev" aria-hidden="true" focusable="false">
                  <use href="/icons.svg#i-chev-down"></use>
                </svg>
              </button>
              <div class="user-menu__list" role="menu" id="${menuId}" aria-label="Account" hidden>
                <a class="user-menu__item" role="menuitem" tabindex="-1" href="/account" data-menu-account
                  >${icon('i-user')}<span>My account</span></a
                >
                <button type="button" class="user-menu__item" role="menuitem" tabindex="-1" data-menu-signout>
                  ${icon('i-logout')}<span>Sign out</span>
                </button>
              </div>
            </div>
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
        <nav class="app__side" aria-label="Primary"><div class="sidenav-groups" data-nav="side"></div></nav>
        <main id="main" class="app__main" tabindex="-1"></main>
      </div>
      <dialog class="app__drawer" id="${drawerId}" aria-label="Menu">
        <div class="app__drawer-head">
          ${brand('app__drawer-brand')}
          <button type="button" class="btn btn--ghost btn--icon" aria-label="Close menu" data-drawer-close>
            ${icon('i-x')}
          </button>
        </div>
        <nav aria-label="Primary"><div class="sidenav-groups" data-nav="drawer"></div></nav>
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
    this.#wireUserMenu();
    this.#renderNav();
  }

  #wireUserMenu() {
    const wrap = /** @type {HTMLElement} */ (this.querySelector('[data-user-menu]'));
    const button = /** @type {HTMLButtonElement} */ (wrap.querySelector('.user-menu__btn'));
    const menu = /** @type {HTMLElement} */ (wrap.querySelector('[role="menu"]'));
    button.addEventListener('click', () => {
      if (menu.hidden) this.#openMenu('first');
      else this.#closeMenu(true);
    });
    button.addEventListener('keydown', (event) => {
      if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
      event.preventDefault();
      this.#openMenu(event.key === 'ArrowDown' ? 'first' : 'last');
    });
    menu.addEventListener('keydown', (event) => {
      const items = this.#menuItems();
      const index = items.indexOf(/** @type {HTMLElement} */ (document.activeElement));
      /** @type {number} */
      let next;
      switch (event.key) {
        case 'ArrowDown':
          next = (index + 1) % items.length;
          break;
        case 'ArrowUp':
          next = (index - 1 + items.length) % items.length;
          break;
        case 'Home':
          next = 0;
          break;
        case 'End':
          next = items.length - 1;
          break;
        case 'Escape':
          event.preventDefault();
          event.stopPropagation();
          this.#closeMenu(true);
          return;
        case 'Tab':
          this.#closeMenu(false);
          return;
        default:
          return;
      }
      event.preventDefault();
      items[next]?.focus();
    });
    menu.querySelector('[data-menu-account]')?.addEventListener('click', () => this.#closeMenu(false));
    menu.querySelector('[data-menu-signout]')?.addEventListener('click', () => {
      this.#closeMenu(true);
      this.dispatchEvent(new CustomEvent('app-sign-out', { bubbles: true }));
    });
  }

  /** @returns {HTMLElement[]} */
  #menuItems() {
    return Array.from(this.querySelectorAll('[data-user-menu] [role="menuitem"]')).filter(
      /** @returns {el is HTMLElement} */ (el) => el instanceof HTMLElement && !el.hidden,
    );
  }

  /** @param {'first' | 'last'} focus */
  #openMenu(focus) {
    const button = this.querySelector('.user-menu__btn');
    const menu = /** @type {HTMLElement | null} */ (this.querySelector('[data-user-menu] [role="menu"]'));
    if (!button || !menu) return;
    menu.hidden = false;
    button.setAttribute('aria-expanded', 'true');
    document.addEventListener('pointerdown', this.#onOutside, true);
    const items = this.#menuItems();
    (focus === 'first' ? items[0] : items[items.length - 1])?.focus();
  }

  /** @param {boolean} returnFocus */
  #closeMenu(returnFocus) {
    const button = /** @type {HTMLElement | null} */ (this.querySelector('.user-menu__btn'));
    const menu = /** @type {HTMLElement | null} */ (this.querySelector('[data-user-menu] [role="menu"]'));
    document.removeEventListener('pointerdown', this.#onOutside, true);
    if (!button || !menu || menu.hidden) return;
    menu.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    if (returnFocus) button.focus();
  }

  #stopTick() {
    if (this.#tick) clearInterval(this.#tick);
    this.#tick = null;
  }

  // The timer ticks only while a user is set, a deadline getter exists and the page is visible.
  #syncTimer() {
    const timer = /** @type {HTMLElement | null} */ (this.querySelector('[data-timer]'));
    if (!timer) return;
    const active = Boolean(this.#user && this.#expiry && this.isConnected);
    if (!active) {
      this.#stopTick();
      timer.hidden = true;
      return;
    }
    this.#renderTimer();
    if (document.visibilityState === 'hidden') {
      this.#stopTick();
    } else if (!this.#tick) {
      this.#tick = setInterval(() => this.#renderTimer(), 1000);
    }
  }

  #renderTimer() {
    const timer = /** @type {HTMLElement} */ (this.querySelector('[data-timer]'));
    const deadline = this.#expiry?.() ?? null;
    timer.hidden = deadline === null;
    if (deadline === null) return;
    /** @type {HTMLElement} */ (timer.querySelector('[data-timer-value]')).textContent = formatRemaining(
      deadline - Date.now(),
    );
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
    const groups = this.#groups
      .map((g) => ({
        group: g.group,
        items: g.items.filter((item) => !item.permission || this.session.hasPermission(item.permission)),
      }))
      .filter((g) => g.items.length > 0);
    for (const container of this.querySelectorAll('[data-nav]')) {
      const where = container.getAttribute('data-nav');
      container.replaceChildren(
        html`${groups.map((g, i) => {
          const labelId = `app-nav-${this.#id}-${where}-${i}`;
          return html`<div class="sidenav__group">
            <span class="sidenav__label" id="${labelId}">${g.group}</span>
            <ul class="sidenav" aria-labelledby="${labelId}">
              ${g.items.map(
                (item) =>
                  html`<li>
                    <a class="sidenav__item" href="${item.route}"
                      >${icon(item.icon)}<span class="sidenav__text">${item.label}</span></a
                    >
                  </li>`,
              )}
            </ul>
          </div>`;
        })}`,
      );
    }
    this.#markCurrent();
  }

  /**
   * Marks the link of the page shown, or of its section for a sub-page (`/admin/users/…` marks Users): the
   * longest nav route that is the path or a whole-segment prefix of it. `/` matches only itself.
   */
  #markCurrent = () => {
    const path = location.pathname;
    const links = Array.from(this.querySelectorAll('[data-nav] a.sidenav__item'));
    /** @param {string} href */
    const matches = (href) => href === path || (href !== '/' && path.startsWith(`${href}/`));
    const best = links
      .map((link) => link.getAttribute('href') ?? '')
      .filter(matches)
      .reduce((longest, href) => (href.length > longest.length ? href : longest), '');
    for (const link of links) {
      if (best && link.getAttribute('href') === best) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    }
  };
}

if (!customElements.get('app-shell')) customElements.define('app-shell', AppShell);
