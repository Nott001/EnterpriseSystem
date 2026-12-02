// @ts-check
/**
 * <pos-cash-keypad label="Cash received">: the cash amount field with an on-screen keypad (design system §11).
 *
 * - The amount is a real text input (`inputmode="decimal"`), so a keyboard or a barcode-scanner-style keypad
 *   types into it; the 7-8-9 keypad, 00, the decimal point, ⌫ and Clear edit the same text (56px keys).
 * - `quick` (centavos[]) shows quick-amount buttons: exact, then the next ₱100 / ₱500 / ₱1,000 bills.
 * - Every change emits a bubbling `pos-keypad-change` with `{ text, centavos }`; invalid text counts as 0.
 * - `value` (centavos) sets the amount; `clear()` empties it.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';
import { keypadPress, keypadValue } from '../../modules/sales/register-model.js';

const KEYS = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '00', '0', '.'];
let keypadCount = 0;

export class PosCashKeypad extends HTMLElement {
  /** @type {HTMLInputElement | null} */
  #input = null;
  /** @type {HTMLElement | null} */
  #quick = null;
  /** @type {number[]} */
  #amounts = [];

  connectedCallback() {
    if (this.#input) return;
    const id = `pos-keypad-${(keypadCount += 1)}`;
    this.replaceChildren(
      html`<div class="stack stack--sm">
        <label class="tender__display" for="${id}">
          <span class="tender__label">${this.getAttribute('label') ?? 'Cash received'}</span>
          <input
            id="${id}"
            class="tender__value tender__input"
            inputmode="decimal"
            autocomplete="off"
            spellcheck="false"
            placeholder="0.00"
            data-keypad-input
          />
        </label>
        <div class="quick-cash" role="group" aria-label="Quick amounts" data-quick></div>
        <div class="keypad" role="group" aria-label="Keypad">
          ${KEYS.map((k) => html`<button type="button" class="key" data-key="${k}">${k}</button>`)}
          <button type="button" class="key key--fn" data-key="back" aria-label="Delete last digit">⌫</button>
          <button type="button" class="key key--fn" data-key="clear">Clear</button>
        </div>
      </div>`,
    );
    this.#input = /** @type {HTMLInputElement} */ (this.querySelector('[data-keypad-input]'));
    this.#quick = /** @type {HTMLElement} */ (this.querySelector('[data-quick]'));
    this.#renderQuick();
    this.#input.addEventListener('input', () => this.#changed());
    this.addEventListener('click', (event) => {
      const button = /** @type {HTMLElement | null} */ (/** @type {HTMLElement} */ (event.target).closest('button'));
      if (!button || !this.#input) return;
      if (button.dataset.key) {
        this.#input.value = keypadPress(this.#input.value.replace(/,/g, ''), button.dataset.key);
        this.#changed();
      } else if (button.dataset.amount) {
        this.value = Number(button.dataset.amount);
      }
    });
  }

  /** @param {number[]} amounts */
  set quick(amounts) {
    this.#amounts = Array.isArray(amounts) ? amounts : [];
    this.#renderQuick();
  }

  /** The amount in centavos (0 when empty or invalid). */
  get value() {
    return keypadValue(this.#input?.value.replace(/,/g, '') ?? '');
  }

  /** @param {number} centavos */
  set value(centavos) {
    if (!this.#input) return;
    this.#input.value = centavos > 0 ? (centavos / 100).toFixed(2) : '';
    this.#changed();
  }

  clear() {
    this.value = 0;
  }

  focus() {
    this.#input?.focus();
  }

  #renderQuick() {
    if (!this.#quick) return;
    this.#quick.replaceChildren(
      html`${this.#amounts.map(
        (a, i) =>
          html`<button
            type="button"
            class="btn btn--neutral"
            data-amount="${String(a)}"
            aria-label="${i === 0 ? `Exact amount ${formatCentavos(a)}` : formatCentavos(a)}"
          >
            ${i === 0 ? 'Exact' : formatCentavos(a)}
          </button>`,
      )}`,
    );
    this.#quick.hidden = this.#amounts.length === 0;
  }

  #changed() {
    emit(this, 'pos-keypad-change', { text: this.#input?.value ?? '', centavos: this.value });
  }
}

if (!customElements.get('pos-cash-keypad')) customElements.define('pos-cash-keypad', PosCashKeypad);
