// @ts-check
/**
 * <pos-shift-open>: the "open a shift" card (spec 09 §2 step 2): the opening float in pesos and Open shift.
 *
 * Emits a bubbling `pos-shift-open` with `{ floatCentavos }` once the amount parses (0 to ₱1,000,000.00).
 * `error` (text) shows a server error under the field; `busy` disables the button.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import { parseMoney } from '../../core/money.js';
import '../app-form-field.js';

const MAX_FLOAT = 100_000_000;

export class PosShiftOpen extends HTMLElement {
  connectedCallback() {
    if (this.firstElementChild) return;
    this.replaceChildren(
      html`<section class="card stack" aria-labelledby="pos-shift-open-h">
        <h2 id="pos-shift-open-h" class="card__title">Open a shift</h2>
        <p class="text-muted">Count the cash in the drawer and enter it as the opening float.</p>
        <form class="stack" novalidate>
          <app-form-field label="Opening float (₱)" required>
            <input class="input" name="float" inputmode="decimal" autocomplete="off" />
          </app-form-field>
          <button type="submit" class="btn btn--primary btn--lg">Open shift</button>
        </form>
      </section>`,
    );
    const form = /** @type {HTMLFormElement} */ (this.querySelector('form'));
    const input = /** @type {HTMLInputElement} */ (form.elements.namedItem('float'));
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      let value = NaN;
      try {
        value = parseMoney(input.value);
      } catch {
        // stays NaN
      }
      if (!Number.isInteger(value) || value < 0 || value > MAX_FLOAT) {
        this.error = 'Enter an amount from 0.00 to 1,000,000.00.';
        input.focus();
        return;
      }
      this.error = null;
      emit(this, 'pos-shift-open', { floatCentavos: value });
    });
  }

  /** @param {string | null} text */
  set error(text) {
    const field = this.querySelector('app-form-field');
    if (text) field?.setAttribute('error', text);
    else field?.removeAttribute('error');
  }

  /** @param {boolean} busy */
  set busy(busy) {
    const button = /** @type {HTMLButtonElement | null} */ (this.querySelector('button[type="submit"]'));
    if (button) button.disabled = busy;
  }

  focus() {
    /** @type {HTMLElement | null} */ (this.querySelector('input'))?.focus();
  }
}

if (!customElements.get('pos-shift-open')) customElements.define('pos-shift-open', PosShiftOpen);
