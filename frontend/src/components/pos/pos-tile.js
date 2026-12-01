// @ts-check
/**
 * <pos-tile>: one product tile (spec 08, ADR 029 item 17). Shared by the builder preview and the cashier
 * register (spec 09), so both look and behave the same.
 *
 * Set `tile` (a {@link PosTileModel}). The tile is a native <button> (touch, mouse and keyboard; at least
 * 44px high). Text on a tile colour is always white; the server guarantees 4.5:1 contrast (ADR 029 item 8).
 * Activating it emits a bubbling `pos-tile-select` with `{ id }`. `disabled` (inactive products in a
 * preview) dims it and blocks selection.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import '../../styles/pos.css';
import { formatCentavos } from '../../core/money.js';

/**
 * @typedef {object} PosTileModel
 * @property {string} id Product ULID.
 * @property {string} name
 * @property {number} priceCentavos The price the cashier charges before modifiers.
 * @property {string | null} [color] `#RRGGBB` tile colour, else the theme colour.
 * @property {string | null} [imageUrl]
 * @property {string[]} [captions] Custom-field values shown on the tile (`show_on_tile`).
 * @property {string | null} [badge] e.g. "Bundle".
 * @property {boolean} [disabled]
 * @property {string | null} [note] Why it is disabled, read by screen readers.
 */

/** @typedef {{ size?: 'S' | 'M' | 'L', showImage?: boolean, showPrice?: boolean }} PosTileOptions */

/** Two letters for a tile without an image. @param {string} name */
export function tileInitials(name) {
  const words = name.trim().split(/\s+/).filter(Boolean);
  return (words.length > 1 ? words[0][0] + words[1][0] : (words[0] ?? '?').slice(0, 2)).toUpperCase();
}

export class PosTile extends HTMLElement {
  /** @type {PosTileModel | null} */
  #tile = null;
  /** @type {PosTileOptions} */
  #options = {};

  /** @param {PosTileModel | null} tile */
  set tile(tile) {
    this.#tile = tile;
    this.#render();
  }

  get tile() {
    return this.#tile;
  }

  /** @param {PosTileOptions} options */
  set options(options) {
    this.#options = options ?? {};
    this.#render();
  }

  connectedCallback() {
    this.#render();
  }

  #render() {
    if (!this.isConnected) return;
    const tile = this.#tile;
    if (!tile) {
      this.replaceChildren();
      return;
    }
    const { size = 'M', showImage = true, showPrice = true } = this.#options;
    const fragment = html`<button
      type="button"
      class="pos-tile ${`pos-tile--${size.toLowerCase()}`} ${tile.color ? 'pos-tile--colored' : ''}"
      data-id="${tile.id}"
      aria-disabled="${tile.disabled ? 'true' : 'false'}"
    >
      ${
        showImage
          ? html`<span class="pos-tile__media" aria-hidden="true"
              >${
                tile.imageUrl
                  ? html`<img src="${tile.imageUrl}" alt="" loading="lazy" width="160" height="160" />`
                  : html`<span class="pos-tile__initials">${tileInitials(tile.name)}</span>`
              }</span
            >`
          : null
      }
      ${tile.badge ? html`<span class="pos-tile__badge">${tile.badge}</span>` : null}
      <span class="pos-tile__name">${tile.name}</span>
      ${(tile.captions ?? []).filter(Boolean).map((c) => html`<span class="pos-tile__caption">${c}</span>`)}
      ${showPrice ? html`<span class="pos-tile__price">${formatCentavos(tile.priceCentavos)}</span>` : null}
      ${tile.note ? html`<span class="visually-hidden">${`, ${tile.note}`}</span>` : null}
    </button>`;
    const button = /** @type {HTMLButtonElement} */ (fragment.firstElementChild);
    // CSSOM, not a style attribute: the CSP allows no inline styles (style-src 'self').
    if (tile.color && /^#[0-9A-Fa-f]{6}$/.test(tile.color)) button.style.setProperty('--pos-tile-color', tile.color);
    button.addEventListener('click', () => {
      if (this.#tile && !this.#tile.disabled) emit(this, 'pos-tile-select', { id: this.#tile.id });
    });
    this.replaceChildren(fragment);
  }
}

if (!customElements.get('pos-tile')) customElements.define('pos-tile', PosTile);
