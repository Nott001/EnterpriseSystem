// @ts-check
/**
 * <pos-tile-grid>: the tile grid of one subpage (spec 08 §3.2 preview, spec 09 register). Unit-tested once
 * and used by both (acceptance criterion 7).
 *
 * Set `tiles` (PosTileModel[]) and `layout` ({ columns 2–8, tile_size S|M|L, show_images, show_prices }).
 * Columns apply from 1100px; narrower screens use fewer columns so tiles stay at least 44px and readable
 * (2 on phones, up to 4 on tablets). Arrow keys move focus between tiles in reading order, Home/End jump
 * to the ends. Tile selections bubble up as `pos-tile-select`. An empty grid shows the `empty` text.
 */
import { html } from '../../core/html.js';
import './pos-tile.js';

/** @typedef {import('./pos-tile.js').PosTileModel} PosTileModel */
/** @typedef {{ columns?: number, tile_size?: 'S' | 'M' | 'L', show_images?: boolean, show_prices?: boolean }} PosGridLayout */

export const DEFAULT_LAYOUT = Object.freeze({ columns: 4, tile_size: 'M', show_images: true, show_prices: true });

export class PosTileGrid extends HTMLElement {
  /** @type {PosTileModel[]} */
  #tiles = [];
  /** @type {Required<PosGridLayout>} */
  #layout = { ...DEFAULT_LAYOUT };

  /** @param {PosTileModel[]} tiles */
  set tiles(tiles) {
    this.#tiles = Array.isArray(tiles) ? tiles : [];
    this.#render();
  }

  get tiles() {
    return this.#tiles;
  }

  /** @param {PosGridLayout | null | undefined} layout */
  set layout(layout) {
    this.#layout = { ...DEFAULT_LAYOUT, ...(layout ?? {}) };
    this.#render();
  }

  get layout() {
    return this.#layout;
  }

  connectedCallback() {
    this.#render();
    if (this.dataset.keys) return;
    this.dataset.keys = '1';
    this.addEventListener('keydown', (event) => this.#onKey(event));
  }

  #render() {
    if (!this.isConnected) return;
    const columns = Math.min(8, Math.max(2, Number(this.#layout.columns) || 4));
    this.style.setProperty('--pos-columns', String(columns));
    this.setAttribute('role', 'group');
    if (!this.hasAttribute('aria-label')) this.setAttribute('aria-label', 'Products');
    if (this.#tiles.length === 0) {
      this.replaceChildren(
        html`<p class="pos-grid__empty">${this.getAttribute('empty') ?? 'No products on this page yet.'}</p>`,
      );
      return;
    }
    const list = html`<ul class="pos-grid" role="list">
      ${this.#tiles.map(() => html`<li class="pos-grid__cell"><pos-tile></pos-tile></li>`)}
    </ul>`;
    const cells = /** @type {import('./pos-tile.js').PosTile[]} */ (Array.from(list.querySelectorAll('pos-tile')));
    this.replaceChildren(list);
    const options = {
      size: this.#layout.tile_size,
      showImage: this.#layout.show_images !== false,
      showPrice: this.#layout.show_prices !== false,
    };
    cells.forEach((cell, i) => {
      cell.options = options;
      cell.tile = this.#tiles[i];
    });
  }

  /** @param {KeyboardEvent} event */
  #onKey(event) {
    const buttons = /** @type {HTMLButtonElement[]} */ (Array.from(this.querySelectorAll('.pos-tile')));
    const index = buttons.indexOf(/** @type {HTMLButtonElement} */ (document.activeElement));
    if (index < 0) return;
    const columns = this.#visibleColumns(buttons);
    /** @type {Record<string, number>} */
    const moves = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: columns, ArrowUp: -columns };
    let next;
    if (event.key in moves) next = index + moves[event.key];
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = buttons.length - 1;
    else return;
    event.preventDefault();
    buttons[Math.min(buttons.length - 1, Math.max(0, next))]?.focus();
  }

  /** Columns actually shown (the CSS caps them on narrow screens). @param {HTMLElement[]} buttons */
  #visibleColumns(buttons) {
    const first = buttons[0]?.getBoundingClientRect().top;
    const sameRow = buttons.filter((b) => b.getBoundingClientRect().top === first).length;
    return sameRow > 0 && sameRow < buttons.length ? sameRow : Math.max(1, sameRow || 1);
  }
}

if (!customElements.get('pos-tile-grid')) customElements.define('pos-tile-grid', PosTileGrid);
