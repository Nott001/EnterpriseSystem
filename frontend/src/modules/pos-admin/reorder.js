// @ts-check
/**
 * A reorderable list (ADR 029 item 18): drag with Pointer Events (mouse, touch and pen) on the handle, or use
 * the keyboard and buttons. Every move is announced in the live region.
 *
 * - The handle is a button: ArrowUp/ArrowDown (or ArrowLeft/ArrowRight) move the row by one, Home/End to the
 *   ends; focus stays on the moved row's handle.
 * - Each row also has "Move up" and "Move down" buttons (44px), so touch and switch users need no drag.
 * - Dragging lifts the row, moves it as the pointer crosses other rows' midpoints, and commits on release;
 *   Escape or pointer cancel puts it back.
 *
 * `onMove(order, item)` receives the new order (a copy) after each committed move; the owner saves it and
 * may call `update(items)` with the server's answer.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';

/**
 * @template T
 * @typedef {object} ReorderOptions
 * @property {string} label Accessible name of the list, e.g. "Pages".
 * @property {(item: T) => string} name What a row is called in announcements and button labels.
 * @property {(item: T) => string} key Stable id of a row.
 * @property {(item: T, index: number) => DocumentFragment | Node} content The row body (name, details, actions).
 * @property {(order: T[], item: T) => void | Promise<void>} onMove
 * @property {boolean} [disabled] Read-only: no handles or move buttons.
 * @property {string} [empty] Text for an empty list.
 */

/**
 * @template T
 * @param {ReorderOptions<T>} options
 */
export function createReorderList(options) {
  /** @type {T[]} */
  let items = [];
  const root = /** @type {HTMLUListElement} */ (
    html`<ul class="reorder" role="list" aria-label="${options.label}"></ul>`.firstElementChild
  );

  /** @param {number} from @param {number} to @param {boolean} [refocus] */
  const move = async (from, to, refocus = true) => {
    if (to < 0 || to >= items.length || from === to) return;
    const next = items.slice();
    const [item] = next.splice(from, 1);
    next.splice(to, 0, item);
    items = next;
    render();
    announce(`${options.name(item)} moved to position ${to + 1} of ${items.length}.`);
    if (refocus) {
      /** @type {HTMLElement | null} */ (
        root.querySelector(`[data-key="${CSS.escape(options.key(item))}"] [data-handle]`)
      )?.focus();
    }
    await options.onMove(items.slice(), item);
  };

  const render = () => {
    if (items.length === 0) {
      root.replaceChildren(html`<li class="reorder__empty">${options.empty ?? 'Nothing here yet.'}</li>`);
      return;
    }
    root.replaceChildren(
      ...items.map((item, index) => {
        const name = options.name(item);
        const row = html`<li class="reorder__row" data-key="${options.key(item)}">
          ${
            options.disabled
              ? null
              : html`<button
                  type="button"
                  class="btn btn--ghost btn--icon reorder__handle"
                  data-handle
                  aria-label="${`Reorder ${name}, position ${index + 1} of ${items.length}. Use the arrow keys to move.`}"
                >
                  <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-menu"></use></svg>
                </button>`
          }
          <div class="reorder__content"></div>
          ${
            options.disabled
              ? null
              : html`<div class="reorder__moves">
                  <button type="button" class="btn btn--ghost btn--icon" data-up aria-label="${`Move ${name} up`}">
                    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-up"></use></svg>
                  </button>
                  <button type="button" class="btn btn--ghost btn--icon" data-down aria-label="${`Move ${name} down`}">
                    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-down"></use></svg>
                  </button>
                </div>`
          }
        </li>`;
        /** @type {HTMLElement} */ (row.querySelector('.reorder__content')).append(options.content(item, index));
        const up = /** @type {HTMLButtonElement | null} */ (row.querySelector('[data-up]'));
        const down = /** @type {HTMLButtonElement | null} */ (row.querySelector('[data-down]'));
        if (up) up.disabled = index === 0;
        if (down) down.disabled = index === items.length - 1;
        return row;
      }),
    );
  };

  const indexOfRow = (/** @type {Element | null} */ el) => {
    const row = el?.closest('.reorder__row');
    return row ? Array.from(root.children).indexOf(row) : -1;
  };

  root.addEventListener('click', (event) => {
    const target = /** @type {HTMLElement} */ (event.target);
    const index = indexOfRow(target);
    if (index < 0) return;
    if (target.closest('[data-up]')) void move(index, index - 1, false).then(() => focusMove(index - 1, 'up'));
    else if (target.closest('[data-down]')) void move(index, index + 1, false).then(() => focusMove(index + 1, 'down'));
  });

  /** Keeps focus on the same move button after the row moved, or on the other one at the ends. @param {number} index @param {'up' | 'down'} dir */
  const focusMove = (index, dir) => {
    const row = root.children[index];
    const preferred = /** @type {HTMLButtonElement | null} */ (
      row?.querySelector(dir === 'up' ? '[data-up]' : '[data-down]')
    );
    const other = /** @type {HTMLButtonElement | null} */ (
      row?.querySelector(dir === 'up' ? '[data-down]' : '[data-up]')
    );
    (preferred && !preferred.disabled ? preferred : other)?.focus();
  };

  root.addEventListener('keydown', (event) => {
    const target = /** @type {HTMLElement} */ (event.target);
    if (!target.closest('[data-handle]')) return;
    const index = indexOfRow(target);
    /** @type {Record<string, number>} */
    const to = {
      ArrowUp: index - 1,
      ArrowLeft: index - 1,
      ArrowDown: index + 1,
      ArrowRight: index + 1,
      Home: 0,
      End: items.length - 1,
    };
    if (!(event.key in to)) return;
    event.preventDefault();
    void move(index, to[event.key]);
  });

  // Pointer drag on the handle.
  /** @type {{ from: number, current: number, pointerId: number } | null} */
  let drag = null;
  root.addEventListener('pointerdown', (event) => {
    const handle = /** @type {HTMLElement} */ (event.target).closest('[data-handle]');
    if (!handle || options.disabled || (event.pointerType === 'mouse' && event.button !== 0)) return;
    const index = indexOfRow(handle);
    drag = { from: index, current: index, pointerId: event.pointerId };
    handle.setPointerCapture?.(event.pointerId);
    root.children[index]?.classList.add('is-dragging');
    event.preventDefault();
  });
  root.addEventListener('pointermove', (event) => {
    const active = drag;
    if (!active || event.pointerId !== active.pointerId) return;
    const rows = Array.from(root.children);
    let target = active.current;
    rows.forEach((row, i) => {
      const box = row.getBoundingClientRect();
      if (i < active.current && event.clientY < box.top + box.height / 2) target = Math.min(target, i);
      if (i > active.current && event.clientY > box.top + box.height / 2) target = Math.max(target, i);
    });
    if (target !== active.current) {
      const row = rows[active.current];
      const ref = rows[target];
      if (target < active.current) ref.before(row);
      else ref.after(row);
      active.current = target;
    }
  });
  const endDrag = (/** @type {PointerEvent} */ event, /** @type {boolean} */ commit) => {
    if (!drag || event.pointerId !== drag.pointerId) return;
    const { from, current } = drag;
    drag = null;
    if (commit && from !== current) void move(from, current);
    else render();
  };
  root.addEventListener('pointerup', (event) => endDrag(event, true));
  root.addEventListener('pointercancel', (event) => endDrag(event, false));
  root.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && drag) {
      drag = null;
      render();
    }
  });

  return {
    element: root,
    /** @param {T[]} next */
    update(next) {
      items = next.slice();
      render();
    },
    get items() {
      return items.slice();
    },
  };
}
