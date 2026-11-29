// @ts-check
/**
 * <app-pagination page size total>: server-side pager inside `<nav aria-label="Pagination">`.
 *
 * - Previous / Next and numbered page buttons (44px, `aria-current="page"` on the current
 *   one, long ranges windowed with gaps) from 720px; a compact "Page N of M" on phones.
 * - Page-size select with 10, 25, 50 and 100 rows; a size above 100 is never offered or used.
 * - Emits a bubbling `app-page-change` with `{ page, size }`; choosing a new size returns to
 *   page 1. The element updates its own attributes; the owner refetches and may set them again.
 */
import { emit } from '../core/events.js';
import { html } from '../core/html.js';

export const PAGE_SIZES = /** @type {const} */ ([10, 25, 50, 100]);
const DEFAULT_SIZE = 25;
let pagerCount = 0;

/**
 * @param {string | null} text
 * @param {number} fallback
 */
function positiveInt(text, fallback) {
  const n = Number(text);
  return Number.isSafeInteger(n) && n > 0 ? n : fallback;
}

/**
 * Page numbers to show, with `null` for a gap: first, last, and the current page ±1.
 * @param {number} page
 * @param {number} pages
 * @returns {(number | null)[]}
 */
function pageWindow(page, pages) {
  if (pages <= 7) return Array.from({ length: pages }, (_, i) => i + 1);
  const keep = new Set([1, pages, page - 1, page, page + 1].filter((p) => p >= 1 && p <= pages));
  if (page <= 3) [2, 3, 4].forEach((p) => keep.add(p));
  if (page >= pages - 2) [pages - 3, pages - 2, pages - 1].forEach((p) => keep.add(p));
  /** @type {(number | null)[]} */
  const out = [];
  let previous = 0;
  for (const p of [...keep].sort((a, b) => a - b)) {
    if (p - previous > 1) out.push(null);
    out.push(p);
    previous = p;
  }
  return out;
}

/** @param {HTMLElement} el */
function isShown(el) {
  return typeof el.checkVisibility === 'function' ? el.checkVisibility() : true;
}

export class AppPagination extends HTMLElement {
  static observedAttributes = ['page', 'size', 'total'];

  #id = `app-pager-${++pagerCount}`;
  #rendered = false;

  connectedCallback() {
    if (!this.#rendered) {
      this.addEventListener('click', (event) => this.#onClick(event));
      this.addEventListener('change', (event) => this.#onSizeChange(event));
    }
    this.#render();
  }

  attributeChangedCallback() {
    if (this.#rendered) this.#render();
  }

  /** Page size, clamped to the offered sizes (never above 100). */
  get size() {
    const wanted = positiveInt(this.getAttribute('size'), DEFAULT_SIZE);
    return PAGE_SIZES.find((s) => s >= wanted) ?? PAGE_SIZES[PAGE_SIZES.length - 1];
  }

  get total() {
    const n = Number(this.getAttribute('total'));
    return Number.isSafeInteger(n) && n > 0 ? n : 0;
  }

  get pages() {
    return Math.max(1, Math.ceil(this.total / this.size));
  }

  /** Current page, clamped to 1…pages. */
  get page() {
    return Math.min(positiveInt(this.getAttribute('page'), 1), this.pages);
  }

  #render() {
    const active = document.activeElement instanceof HTMLElement && this.contains(document.activeElement);
    const focusKey = active ? this.#focusKey(/** @type {HTMLElement} */ (document.activeElement)) : null;
    const { page, pages, size } = this;
    const selectId = `${this.#id}-size`;

    const items = pageWindow(page, pages).map((p) =>
      p === null
        ? html`<li><span class="pager__gap" aria-hidden="true">…</span></li>`
        : html`<li>
            <button type="button" class="pager__btn" data-page="${p}" aria-label="${`Page ${p}`}">${p}</button>
          </li>`,
    );
    const fragment = html`<nav class="pager" aria-label="Pagination">
      <div class="pager__size">
        <label for="${selectId}">Rows per page</label>
        <select class="select" id="${selectId}" data-pager-size>
          ${PAGE_SIZES.map((s) => html`<option value="${s}">${s}</option>`)}
        </select>
      </div>
      <div class="pager__nav">
        <button type="button" class="pager__btn" data-action="prev" aria-label="Previous page">
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-chev-left"></use></svg>
        </button>
        <span class="pager__status">Page ${page} of ${pages}</span>
        <ul class="pager__pages">
          ${items}
        </ul>
        <button type="button" class="pager__btn" data-action="next" aria-label="Next page">
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-chev-right"></use></svg>
        </button>
      </div>
    </nav>`;

    const select = /** @type {HTMLSelectElement} */ (fragment.querySelector('select'));
    select.value = String(size);
    fragment.querySelector(`[data-page="${page}"]`)?.setAttribute('aria-current', 'page');
    /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-action="prev"]')).disabled = page <= 1;
    /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-action="next"]')).disabled = page >= pages;

    this.replaceChildren(fragment);
    this.#rendered = true;
    if (focusKey) this.#restoreFocus(focusKey);
  }

  /** @param {HTMLElement} el */
  #focusKey(el) {
    if (el.matches('select')) return 'size';
    const action = el.getAttribute('data-action');
    return action ?? 'page';
  }

  /** @param {string} key */
  #restoreFocus(key) {
    /** @type {(HTMLElement | null)[]} */
    const candidates = [];
    if (key === 'size') candidates.push(this.querySelector('select'));
    if (key === 'prev' || key === 'next') candidates.push(this.querySelector(`[data-action="${key}"]`));
    candidates.push(
      this.querySelector('[aria-current="page"]'),
      this.querySelector('[data-action="prev"]'),
      this.querySelector('[data-action="next"]'),
      this.querySelector('select'),
    );
    const target = candidates.find(
      (el) => el instanceof HTMLElement && !(/** @type {HTMLButtonElement} */ (el).disabled) && isShown(el),
    );
    target?.focus();
  }

  /** @param {Event} event */
  #onClick(event) {
    const button = event.target instanceof Element ? event.target.closest('button') : null;
    if (!button || !this.contains(button) || button.disabled) return;
    const action = button.getAttribute('data-action');
    const page = this.page;
    let next = page;
    if (action === 'prev') next = page - 1;
    else if (action === 'next') next = page + 1;
    else if (button.hasAttribute('data-page')) next = Number(button.getAttribute('data-page'));
    next = Math.min(Math.max(1, next), this.pages);
    if (next === page) return;
    this.#change(next, this.size);
  }

  /** @param {Event} event */
  #onSizeChange(event) {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement) || !select.hasAttribute('data-pager-size')) return;
    event.stopPropagation();
    const size = Number(select.value);
    if (!PAGE_SIZES.includes(/** @type {any} */ (size)) || size === this.size) return;
    this.#change(1, size);
  }

  /**
   * @param {number} page
   * @param {number} size
   */
  #change(page, size) {
    if (this.getAttribute('size') !== String(size)) this.setAttribute('size', String(size));
    if (this.getAttribute('page') !== String(page)) this.setAttribute('page', String(page));
    emit(this, 'app-page-change', { page, size });
  }
}

if (!customElements.get('app-pagination')) customElements.define('app-pagination', AppPagination);
