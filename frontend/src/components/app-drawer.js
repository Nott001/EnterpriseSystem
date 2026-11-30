// @ts-check
/**
 * <app-drawer heading="…">: a side sheet on a native modal <dialog>. Below 720px it fills the
 * screen; from 720px it slides in from the inline end (styles/admin.css).
 *
 * - Children move into the scrolling body; `body` gives the owner that element to refill.
 * - `open()` shows it modally (the browser keeps focus inside) and focuses `[autofocus]`, else
 *   the first control in the body, else the heading, which carries `tabindex="-1"`.
 * - Esc, the native `cancel` event and Close call `close()`. Closing returns focus to the
 *   element focused before `open()` and emits a bubbling `app-drawer-close`.
 * - The dialog is labelled by its heading.
 */
import { emit } from '../core/events.js';
import { html } from '../core/html.js';
import { focusableElements } from '../core/a11y.js';

let drawerCount = 0;

export class AppDrawer extends HTMLElement {
  static observedAttributes = ['heading'];

  /** @type {HTMLDialogElement | null} */
  #dialog = null;
  /** @type {HTMLElement | null} */
  #title = null;
  /** @type {HTMLElement | null} */
  #body = null;
  /** @type {HTMLElement | null} */
  #opener = null;

  connectedCallback() {
    if (this.#dialog) return;
    const id = `app-drawer-title-${++drawerCount}`;
    const fragment = html`<dialog class="drawer" aria-labelledby="${id}">
      <div class="drawer__head">
        <h2 class="drawer__title wrap-anywhere" id="${id}" tabindex="-1"></h2>
        <button type="button" class="btn btn--ghost btn--icon" aria-label="Close" data-drawer-close>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-x"></use></svg>
        </button>
      </div>
      <div class="drawer__body"></div>
    </dialog>`;
    const dialog = /** @type {HTMLDialogElement} */ (fragment.firstElementChild);
    const body = /** @type {HTMLElement} */ (dialog.querySelector('.drawer__body'));
    body.append(...Array.from(this.childNodes));
    this.#dialog = dialog;
    this.#body = body;
    this.#title = /** @type {HTMLElement} */ (dialog.querySelector('.drawer__title'));
    this.append(fragment);
    this.#syncHeading();

    dialog.querySelector('[data-drawer-close]')?.addEventListener('click', () => this.close());
    dialog.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !dialog.open) return;
      event.preventDefault();
      event.stopPropagation();
      this.close();
    });
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      this.close();
    });
    dialog.addEventListener('close', () => this.#afterClose());
  }

  attributeChangedCallback() {
    this.#syncHeading();
  }

  /** The scrolling body; the owner may replace its children. */
  get body() {
    this.connectedCallback();
    return /** @type {HTMLElement} */ (this.#body);
  }

  get isOpen() {
    return Boolean(this.#dialog?.open);
  }

  open() {
    this.connectedCallback();
    const dialog = /** @type {HTMLDialogElement} */ (this.#dialog);
    if (dialog.open) return;
    this.#opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    dialog.showModal();
    this.#initialFocus().focus();
  }

  close() {
    if (this.#dialog?.open) this.#dialog.close();
  }

  #afterClose() {
    const opener = this.#opener;
    this.#opener = null;
    if (opener?.isConnected) opener.focus();
    emit(this, 'app-drawer-close', {});
  }

  /** @returns {HTMLElement} */
  #initialFocus() {
    const dialog = /** @type {HTMLDialogElement} */ (this.#dialog);
    const auto = dialog.querySelector('[autofocus]');
    if (auto instanceof HTMLElement) return auto;
    return focusableElements(/** @type {HTMLElement} */ (this.#body))[0] ?? /** @type {HTMLElement} */ (this.#title);
  }

  #syncHeading() {
    if (this.#title) this.#title.textContent = this.getAttribute('heading') ?? '';
  }
}

if (!customElements.get('app-drawer')) customElements.define('app-drawer', AppDrawer);
