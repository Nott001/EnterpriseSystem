// @ts-check
/**
 * <app-modal heading="…" size="sm|md|lg">: a native modal <dialog> with a header (heading
 * and Close button), a scrolling body and an optional footer. Children move into the body;
 * a child with `slot="footer"` moves into the footer.
 *
 * - `open()` shows it modally and focuses `[autofocus]`, else the first control in the body,
 *   else the first in the footer, else Close.
 * - Esc, the native `cancel` event and Close call `close('cancel')`.
 * - `close(returnValue)` closes, returns focus to the element focused before `open()`, and
 *   emits a bubbling `app-modal-close` event with `{ returnValue }`.
 * - Below 720px it is a full-screen sheet; from 720px a centred card (components.css).
 */
import { emit } from '../core/events.js';
import { html } from '../core/html.js';
import { focusableElements } from '../core/a11y.js';

const SIZES = new Set(['sm', 'md', 'lg']);
let modalCount = 0;

export class AppModal extends HTMLElement {
  static observedAttributes = ['heading', 'size'];

  /** @type {HTMLDialogElement | null} */
  #dialog = null;
  /** @type {HTMLElement | null} */
  #title = null;
  /** @type {HTMLElement | null} */
  #opener = null;

  connectedCallback() {
    if (this.#dialog) return;
    const id = `app-modal-title-${++modalCount}`;
    const fragment = html`<dialog class="modal" aria-labelledby="${id}">
      <div class="modal__head">
        <h2 class="modal__title wrap-anywhere" id="${id}"></h2>
        <button type="button" class="btn btn--ghost btn--icon" aria-label="Close" data-modal-close>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-x"></use></svg>
        </button>
      </div>
      <div class="modal__body"></div>
      <div class="modal__foot"></div>
    </dialog>`;
    const dialog = /** @type {HTMLDialogElement} */ (fragment.firstElementChild);
    const body = /** @type {HTMLElement} */ (dialog.querySelector('.modal__body'));
    const foot = /** @type {HTMLElement} */ (dialog.querySelector('.modal__foot'));
    for (const child of Array.from(this.childNodes)) {
      if (child instanceof Element && child.getAttribute('slot') === 'footer') foot.append(child);
      else body.append(child);
    }
    this.#dialog = dialog;
    this.#title = /** @type {HTMLElement} */ (dialog.querySelector('.modal__title'));
    this.append(fragment);
    this.#syncHeading();
    this.#syncSize();

    dialog.querySelector('[data-modal-close]')?.addEventListener('click', () => this.close('cancel'));
    dialog.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !dialog.open) return;
      event.preventDefault();
      event.stopPropagation();
      this.close('cancel');
    });
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      this.close('cancel');
    });
    dialog.addEventListener('close', () => this.#afterClose());
  }

  attributeChangedCallback() {
    this.#syncHeading();
    this.#syncSize();
  }

  /** True while the dialog is open. */
  get isOpen() {
    return Boolean(this.#dialog?.open);
  }

  /** Shows the dialog modally and moves focus into it. */
  open() {
    this.connectedCallback();
    const dialog = /** @type {HTMLDialogElement} */ (this.#dialog);
    if (dialog.open) return;
    this.#opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    dialog.returnValue = '';
    dialog.showModal();
    this.#initialFocus()?.focus();
  }

  /**
   * Closes the dialog; focus returns to the opener and `app-modal-close` fires.
   * @param {string} [returnValue]
   */
  close(returnValue = '') {
    const dialog = this.#dialog;
    if (!dialog?.open) return;
    dialog.close(returnValue);
  }

  #afterClose() {
    const opener = this.#opener;
    this.#opener = null;
    if (opener?.isConnected) opener.focus();
    emit(this, 'app-modal-close', { returnValue: this.#dialog?.returnValue ?? '' });
  }

  /** @returns {HTMLElement | null} */
  #initialFocus() {
    const dialog = /** @type {HTMLDialogElement} */ (this.#dialog);
    const auto = dialog.querySelector('[autofocus]');
    if (auto instanceof HTMLElement) return auto;
    const body = /** @type {HTMLElement} */ (dialog.querySelector('.modal__body'));
    const foot = /** @type {HTMLElement} */ (dialog.querySelector('.modal__foot'));
    return (
      focusableElements(body)[0] ??
      focusableElements(foot)[0] ??
      /** @type {HTMLElement | null} */ (dialog.querySelector('[data-modal-close]'))
    );
  }

  #syncHeading() {
    if (this.#title) this.#title.textContent = this.getAttribute('heading') ?? '';
  }

  #syncSize() {
    if (!this.#dialog) return;
    const size = this.getAttribute('size') ?? '';
    const chosen = SIZES.has(size) ? size : 'md';
    for (const s of SIZES) this.#dialog.classList.toggle(`modal--${s}`, s === chosen);
  }
}

if (!customElements.get('app-modal')) customElements.define('app-modal', AppModal);
