// @ts-check
/**
 * <app-data-table caption="…" layout="cards|scroll" row-href="/employees/{id}" caption-hidden>
 * A server-side table (ADR 010): the owner fetches a page and sets `rows`, `total`, `page`,
 * `size` and `sort`; the table emits `app-table-query` with `{ page, size, sort }` when the
 * user sorts or pages, and updates its own state so the UI responds at once.
 *
 * - `columns`: `{ key, label, sortable = false, align = 'start' | 'end', format?, card }[]`.
 *   `format(value, row)` returns a string or a Node. `card` places the column in the phone
 *   card: `title` (the card heading), `tag` (beside the heading, e.g. a status tag),
 *   `meta` (a label/value pair, the default) or `hidden`.
 * - `sort` is a column key, `-key` for descending. Sort buttons sit inside `<th>`, which
 *   carries `aria-sort`; a click sorts ascending, a second click descending.
 * - `loading`: `aria-busy="true"` and skeleton rows. No rows: the `slot="empty"` child or a
 *   default "No records yet" state. Paging uses an embedded <app-pagination>.
 * - `layout="cards"` (default): below 720px each row is a card (one link when `row-href` is
 *   set); from 720px a table. `layout="scroll"`: always a table, with a sticky first column
 *   and sticky totals row (`footer`, a row object formatted like the body). From 720px both
 *   pin the last column. Tables scroll inside `<div role="region" tabindex="0">` labelled by
 *   the caption, so keyboard users can scroll them with the arrow keys.
 */
import { emit } from '../core/events.js';
import { html } from '../core/html.js';
import './app-pagination.js';

/**
 * @typedef {object} Column
 * @property {string} key
 * @property {string} label
 * @property {boolean} [sortable]
 * @property {'start' | 'end'} [align]
 * @property {(value: any, row: Record<string, any>) => string | Node} [format]
 * @property {'title' | 'tag' | 'meta' | 'hidden' | 'action'} [card] `action`: a control shown beside the card's
 *   link, never inside it (a button inside a link is invalid HTML).
 */

const WIDE = '(min-width: 720px)';
const SKELETON_ROWS = 5;
const DEFAULT_SIZE = 25;

export class AppDataTable extends HTMLElement {
  static observedAttributes = ['layout', 'caption', 'caption-hidden', 'row-href'];

  /** @type {Column[]} */
  #columns = [];
  /** @type {Record<string, any>[]} */
  #rows = [];
  /** @type {number | null} */
  #total = null;
  #page = 1;
  #size = DEFAULT_SIZE;
  #sort = '';
  #loading = false;
  /** @type {Record<string, any> | null} */
  #footer = null;
  /** @type {Element | null | undefined} */
  #emptySlot;
  /** @type {HTMLElement | null} */
  #pager = null;
  #warnedCaption = false;
  /** @type {MediaQueryList | null} */
  #wide = null;
  #onWideChange = () => this.#syncPinned();

  connectedCallback() {
    // Properties set before the element was upgraded live on the instance; route them
    // through the setters.
    for (const name of ['columns', 'rows', 'total', 'page', 'size', 'sort', 'loading', 'footer']) {
      if (Object.prototype.hasOwnProperty.call(this, name)) {
        const value = /** @type {any} */ (this)[name];
        delete (/** @type {any} */ (this)[name]);
        /** @type {any} */ (this)[name] = value;
      }
    }
    if (this.#emptySlot === undefined) {
      this.#emptySlot = this.querySelector(':scope > [slot="empty"]');
      this.#emptySlot?.remove();
    }
    this.#wide = typeof window.matchMedia === 'function' ? window.matchMedia(WIDE) : null;
    this.#wide?.addEventListener?.('change', this.#onWideChange);
    this.#render();
  }

  disconnectedCallback() {
    this.#wide?.removeEventListener?.('change', this.#onWideChange);
    this.#wide = null;
  }

  attributeChangedCallback() {
    this.#render();
  }

  get columns() {
    return this.#columns;
  }
  set columns(value) {
    this.#columns = Array.isArray(value) ? value : [];
    this.#render();
  }

  get rows() {
    return this.#rows;
  }
  set rows(value) {
    this.#rows = Array.isArray(value) ? value : [];
    this.#render();
  }

  /** Total matching records on the server (defaults to the number of rows given). */
  get total() {
    return this.#total ?? this.#rows.length;
  }
  set total(value) {
    this.#total = Number.isSafeInteger(value) && value >= 0 ? value : null;
    this.#render();
  }

  get page() {
    return this.#page;
  }
  set page(value) {
    this.#page = Number.isSafeInteger(value) && value > 0 ? value : 1;
    this.#render();
  }

  get size() {
    return this.#size;
  }
  set size(value) {
    this.#size = Number.isSafeInteger(value) && value > 0 ? value : DEFAULT_SIZE;
    this.#render();
  }

  get sort() {
    return this.#sort;
  }
  set sort(value) {
    this.#sort = typeof value === 'string' ? value : '';
    this.#render();
  }

  get loading() {
    return this.#loading;
  }
  set loading(value) {
    this.#loading = Boolean(value);
    this.#render();
  }

  /** Totals row (scroll layout), keyed like a body row; null for none. */
  get footer() {
    return this.#footer;
  }
  set footer(value) {
    this.#footer = value && typeof value === 'object' ? value : null;
    this.#render();
  }

  get #layout() {
    return this.getAttribute('layout') === 'scroll' ? 'scroll' : 'cards';
  }

  #caption() {
    const caption = (this.getAttribute('caption') ?? '').trim();
    if (caption) return caption;
    if (!this.#warnedCaption) {
      this.#warnedCaption = true;
      console.error('<app-data-table> needs a caption attribute that names the table.');
    }
    return 'Table';
  }

  #titleColumn() {
    return this.#columns.find((c) => c.card === 'title') ?? this.#columns[0];
  }

  /**
   * @param {Column} column
   * @param {Record<string, any>} row
   * @returns {string | Node}
   */
  #cell(column, row) {
    const value = row[column.key];
    if (column.format) return column.format(value, row);
    return value === null || value === undefined ? '' : String(value);
  }

  /** @param {Record<string, any>} row */
  #href(row) {
    const template = this.getAttribute('row-href');
    if (!template) return null;
    return template.replace(/\{(\w+)\}/g, (_, key) => encodeURIComponent(String(row[key] ?? '')));
  }

  /** @param {Column} column */
  #alignClass(column) {
    return column.align === 'end' ? 'align-end' : '';
  }

  #render() {
    if (!this.isConnected) return;
    const focusedSort =
      document.activeElement instanceof HTMLElement && this.contains(document.activeElement)
        ? document.activeElement.getAttribute('data-sort')
        : null;

    if (this.#loading) this.setAttribute('aria-busy', 'true');
    else this.removeAttribute('aria-busy');

    const caption = this.#caption();
    if (!this.#loading && this.#rows.length === 0) {
      this.replaceChildren(this.#emptyState());
      return;
    }

    const cards = this.#layout === 'cards';
    const tableClass = cards ? 'table table--pinned-last' : 'table table--sticky-first table--sticky-foot';
    const captionClass = this.hasAttribute('caption-hidden') ? 'visually-hidden' : '';
    const fragment = html`<div
        class="${cards ? 'table-wrap hide-below-md' : 'table-wrap'}"
        role="region"
        aria-label="${caption}"
        tabindex="0"
      >
        <table class="${tableClass}">
          <caption class="${captionClass}"></caption>
          <thead>
            <tr>
              ${this.#columns.map((c) => this.#headerCell(c))}
            </tr>
          </thead>
          <tbody>
            ${this.#loading ? this.#skeletonRows() : this.#rows.map((row) => this.#bodyRow(row))}
          </tbody>
          ${this.#footer && !this.#loading ? this.#footerRow(this.#footer) : null}
        </table>
      </div>
      ${cards ? this.#cardList(caption) : null}`;

    /** @type {HTMLElement} */ (fragment.querySelector('caption')).textContent = caption;
    const [sortKey, descending] = this.#sort.startsWith('-') ? [this.#sort.slice(1), true] : [this.#sort, false];
    for (const th of fragment.querySelectorAll('th[data-key]')) {
      if (th.getAttribute('data-key') === sortKey && th.querySelector('[data-sort]')) {
        th.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
      }
    }

    // Keep the pager in place (moving it would drop keyboard focus from its buttons).
    const pager = this.#pagerElement();
    if (pager.parentNode === this) {
      for (const node of Array.from(this.childNodes)) if (node !== pager) node.remove();
      this.insertBefore(fragment, pager);
    } else {
      this.replaceChildren(fragment, pager);
    }
    this.#syncPinned();

    if (focusedSort) {
      const buttons = /** @type {HTMLElement[]} */ (Array.from(this.querySelectorAll('[data-sort]')));
      buttons.find((b) => b.getAttribute('data-sort') === focusedSort)?.focus();
    }
  }

  /** @param {Column} column */
  #headerCell(column) {
    const cell = column.sortable
      ? html`<button type="button" class="table__sort" data-sort="${column.key}">
          <span>${column.label}</span>
          <svg class="i i--sm" aria-hidden="true" focusable="false"><use href="/icons.svg#i-chev-down"></use></svg>
        </button>`
      : column.label;
    return html`<th scope="col" class="${this.#alignClass(column)}" data-key="${column.key}">${cell}</th>`;
  }

  /** @param {Record<string, any>} row */
  #bodyRow(row) {
    const title = this.#titleColumn();
    const href = this.#href(row);
    return html`<tr>
      ${this.#columns.map((c) => {
        const content = this.#cell(c, row);
        if (c !== title || !href) return html`<td class="${this.#alignClass(c)}">${content}</td>`;
        return html`<td class="${this.#alignClass(c)}">
          <a class="table__link" href="${href}">${content}</a>
        </td>`;
      })}
    </tr>`;
  }

  /** @param {Record<string, any>} footer */
  #footerRow(footer) {
    return html`<tfoot>
      <tr>
        ${this.#columns.map((c) => {
          const value = footer[c.key];
          const content =
            value === undefined || value === null ? '' : c.format ? c.format(value, footer) : String(value);
          return html`<td class="${this.#alignClass(c)}">${content}</td>`;
        })}
      </tr>
    </tfoot>`;
  }

  #skeletonRows() {
    return Array.from(
      { length: SKELETON_ROWS },
      () =>
        html`<tr>
          ${this.#columns.map(() => html`<td><span class="skeleton"></span></td>`)}
        </tr>`,
    );
  }

  /** @param {string} caption */
  #cardList(caption) {
    const title = this.#titleColumn();
    const tags = this.#columns.filter((c) => c.card === 'tag');
    const meta = this.#columns.filter((c) => c !== title && (c.card ?? 'meta') === 'meta');
    const actions = this.#columns.filter((c) => c.card === 'action');
    const items = this.#loading
      ? Array.from(
          { length: 3 },
          () =>
            html`<li>
              <div class="record-card">
                <span class="skeleton"></span>
                <span class="skeleton"></span>
              </div>
            </li>`,
        )
      : this.#rows.map((row) => {
          const body = html`<div class="record-card__head">
              <span class="record-card__title">${title ? this.#cell(title, row) : ''}</span>
              ${tags.map((c) => this.#cell(c, row))}
            </div>
            ${
              meta.length > 0
                ? html`<dl class="record-card__meta">
                    ${meta.map(
                      (c) =>
                        html`<dt>${c.label}</dt>
                          <dd class="${this.#alignClass(c)}">${this.#cell(c, row)}</dd>`,
                    )}
                  </dl>`
                : null
            }`;
          const href = this.#href(row);
          const extra =
            actions.length > 0
              ? html`<div class="record-card__actions">${actions.map((c) => this.#cell(c, row))}</div>`
              : null;
          return href
            ? html`<li><a class="record-card" href="${href}">${body}</a>${extra}</li>`
            : html`<li>
                <div class="record-card">${body}</div>
                ${extra}
              </li>`;
        });
    return html`<ul class="record-list hide-from-md" aria-label="${caption}">
      ${items}
    </ul>`;
  }

  #emptyState() {
    if (this.#emptySlot) return this.#emptySlot;
    return html`<div class="empty">
      <div class="empty__icon">
        <svg class="i i--xl" aria-hidden="true" focusable="false"><use href="/icons.svg#i-search"></use></svg>
      </div>
      <p class="empty__title">No records yet</p>
    </div>`;
  }

  #pagerElement() {
    if (!this.#pager) {
      const pager = document.createElement('app-pagination');
      pager.addEventListener('app-page-change', (event) => {
        event.stopPropagation();
        const { page, size } = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
        this.#page = page;
        this.#size = size;
        this.#query();
      });
      this.#pager = pager;
    }
    this.#pager.setAttribute('page', String(this.#page));
    this.#pager.setAttribute('size', String(this.#size));
    this.#pager.setAttribute('total', String(this.total));
    return this.#pager;
  }

  #query() {
    emit(this, 'app-table-query', { page: this.#page, size: this.#size, sort: this.#sort });
  }

  /** Scroll layout pins the last column only from 720px (phones keep the first column sticky). */
  #syncPinned() {
    if (this.#layout !== 'scroll') return;
    this.querySelector('table')?.classList.toggle('table--pinned-last', Boolean(this.#wide?.matches));
  }

  /** @param {Event} event */
  handleEvent(event) {
    const button = event.target instanceof Element ? event.target.closest('[data-sort]') : null;
    if (!button || !this.contains(button)) return;
    const key = /** @type {string} */ (button.getAttribute('data-sort'));
    this.#sort = this.#sort === key ? `-${key}` : key;
    this.#page = 1;
    this.#render();
    this.#query();
  }

  constructor() {
    super();
    this.addEventListener('click', this);
  }
}

if (!customElements.get('app-data-table')) customElements.define('app-data-table', AppDataTable);
