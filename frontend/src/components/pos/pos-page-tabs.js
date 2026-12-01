// @ts-check
/**
 * <pos-page-tabs>: the subpage switcher above a tile grid (spec 08 builder preview, spec 09 register).
 *
 * Set `pages` ([{ id, name }]) and `selected` (an id). Renders 44px pill buttons in a labelled group,
 * each with `aria-pressed`; the row scrolls sideways when it overflows. Left/Right arrows move focus,
 * Home/End jump to the ends, Enter/Space or a tap selects. Selecting emits a bubbling `pos-page-select`
 * with `{ id, index }`.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import '../../styles/pos.css';

/** @typedef {{ id: string, name: string }} PosPage */

export class PosPageTabs extends HTMLElement {
  /** @type {PosPage[]} */
  #pages = [];
  #selected = '';

  /** @param {PosPage[]} pages */
  set pages(pages) {
    this.#pages = Array.isArray(pages) ? pages : [];
    if (!this.#pages.some((p) => p.id === this.#selected)) this.#selected = this.#pages[0]?.id ?? '';
    this.#render();
  }

  get pages() {
    return this.#pages;
  }

  /** @param {string} id */
  set selected(id) {
    this.#selected = id;
    this.#render();
  }

  get selected() {
    return this.#selected;
  }

  connectedCallback() {
    this.#render();
  }

  #render() {
    if (!this.isConnected) return;
    const fragment = html`<div class="pos-tabs" role="group" aria-label="${this.getAttribute('label') ?? 'Pages'}">
      ${this.#pages.map(
        (page) =>
          html`<button
            type="button"
            class="chip pos-tabs__btn"
            data-id="${page.id}"
            aria-pressed="${page.id === this.#selected ? 'true' : 'false'}"
          >
            ${page.name}
          </button>`,
      )}
    </div>`;
    const group = /** @type {HTMLElement} */ (fragment.firstElementChild);
    group.addEventListener('click', (event) => {
      const button = /** @type {HTMLElement} */ (event.target).closest('button[data-id]');
      if (button instanceof HTMLButtonElement) this.#select(button.dataset.id ?? '');
    });
    group.addEventListener('keydown', (event) => {
      const buttons = /** @type {HTMLButtonElement[]} */ (Array.from(group.querySelectorAll('button')));
      const index = buttons.indexOf(/** @type {HTMLButtonElement} */ (document.activeElement));
      if (index < 0) return;
      /** @type {Record<string, number>} */
      const targets = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: buttons.length - 1 };
      if (!(event.key in targets)) return;
      event.preventDefault();
      buttons[(targets[event.key] + buttons.length) % buttons.length]?.focus();
    });
    this.replaceChildren(fragment);
  }

  /** @param {string} id */
  #select(id) {
    const index = this.#pages.findIndex((p) => p.id === id);
    if (index < 0) return;
    this.#selected = id;
    for (const b of this.querySelectorAll('button[data-id]')) {
      b.setAttribute('aria-pressed', b.getAttribute('data-id') === id ? 'true' : 'false');
    }
    emit(this, 'pos-page-select', { id, index });
  }
}

if (!customElements.get('pos-page-tabs')) customElements.define('pos-page-tabs', PosPageTabs);
