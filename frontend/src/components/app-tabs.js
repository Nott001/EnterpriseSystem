// @ts-check
/**
 * <app-tabs label="…" selected="0">: WAI-ARIA tabs with manual activation.
 *
 *   <app-tabs label="Account sections">
 *     <section data-tab="Profile">…</section>
 *     <section data-tab="Security">…</section>
 *   </app-tabs>
 *
 * Each direct child with `data-tab` becomes a tab panel labelled by that text. Arrow keys
 * move focus (wrapping), Home/End jump to the ends, Enter/Space or a click activates.
 * Roving tabindex keeps one tab in the Tab order. The tab list scrolls sideways on phones
 * with an overflow cue (components.css). Emits `app-tab-change` with `{ index, label }`.
 */
import { emit } from '../core/events.js';
import { html } from '../core/html.js';

let tabsCount = 0;

export class AppTabs extends HTMLElement {
  static observedAttributes = ['label', 'selected'];

  /** @type {HTMLElement | null} */
  #list = null;
  /** @type {HTMLButtonElement[]} */
  #tabs = [];
  /** @type {HTMLElement[]} */
  #panels = [];
  #selected = 0;

  connectedCallback() {
    if (this.#list) return;
    const base = `app-tabs-${++tabsCount}`;
    this.#panels = /** @type {HTMLElement[]} */ (Array.from(this.children)).filter((el) => el.hasAttribute('data-tab'));
    const fragment = html`<div class="tabs" role="tablist">
      ${this.#panels.map(
        (panel, i) =>
          html`<button
            type="button"
            class="tabs__btn"
            role="tab"
            id="${`${base}-tab-${i}`}"
            aria-controls="${`${base}-panel-${i}`}"
          >
            ${panel.getAttribute('data-tab') ?? ''}
          </button>`,
      )}
    </div>`;
    this.#list = /** @type {HTMLElement} */ (fragment.firstElementChild);
    this.#tabs = /** @type {HTMLButtonElement[]} */ (Array.from(this.#list.querySelectorAll('[role="tab"]')));
    this.#panels.forEach((panel, i) => {
      panel.id = `${base}-panel-${i}`;
      panel.setAttribute('role', 'tabpanel');
      panel.setAttribute('aria-labelledby', `${base}-tab-${i}`);
      panel.tabIndex = 0;
      panel.classList.add('tabs__panel');
    });
    this.prepend(fragment);

    this.#list.addEventListener('click', (event) => {
      const tab = event.target instanceof Element ? event.target.closest('[role="tab"]') : null;
      const index = this.#tabs.indexOf(/** @type {HTMLButtonElement} */ (tab));
      if (index >= 0) this.select(index);
    });
    this.#list.addEventListener('keydown', (event) => this.#onKeydown(event));

    this.#syncLabel();
    this.#apply(this.#initialIndex(), false);
  }

  attributeChangedCallback(/** @type {string} */ name) {
    if (!this.#list) return;
    if (name === 'label') this.#syncLabel();
    if (name === 'selected') this.#apply(this.#initialIndex(), false);
  }

  get selectedIndex() {
    return this.#selected;
  }

  /**
   * Activates the tab at `index` and emits `app-tab-change` if it changed.
   * @param {number} index
   */
  select(index) {
    this.#apply(index, true);
  }

  #initialIndex() {
    const n = Number(this.getAttribute('selected') || 0);
    return Number.isInteger(n) && n >= 0 && n < this.#tabs.length ? n : 0;
  }

  #syncLabel() {
    const label = this.getAttribute('label');
    if (label) this.#list?.setAttribute('aria-label', label);
    else this.#list?.removeAttribute('aria-label');
  }

  /**
   * @param {number} index
   * @param {boolean} notify
   */
  #apply(index, notify) {
    if (index < 0 || index >= this.#tabs.length) return;
    const changed = index !== this.#selected;
    this.#selected = index;
    this.#tabs.forEach((tab, i) => {
      tab.setAttribute('aria-selected', String(i === index));
      tab.tabIndex = i === index ? 0 : -1;
    });
    this.#panels.forEach((panel, i) => {
      panel.hidden = i !== index;
    });
    if (notify && changed) {
      const label = this.#panels[index].getAttribute('data-tab') ?? '';
      emit(this, 'app-tab-change', { index, label });
    }
  }

  /** @param {KeyboardEvent} event */
  #onKeydown(event) {
    const current = this.#tabs.indexOf(/** @type {HTMLButtonElement} */ (event.target));
    if (current < 0) return;
    const last = this.#tabs.length - 1;
    /** @type {number} */
    let next;
    switch (event.key) {
      case 'ArrowRight':
        next = current === last ? 0 : current + 1;
        break;
      case 'ArrowLeft':
        next = current === 0 ? last : current - 1;
        break;
      case 'Home':
        next = 0;
        break;
      case 'End':
        next = last;
        break;
      case 'Enter':
      case ' ':
        event.preventDefault();
        this.select(current);
        return;
      default:
        return;
    }
    event.preventDefault();
    const tab = this.#tabs[next];
    tab.focus();
    tab.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
  }
}

if (!customElements.get('app-tabs')) customElements.define('app-tabs', AppTabs);
