// @ts-check
/**
 * <app-money-input name value required min max>: a peso amount field. `value`, `min` and
 * `max` are integer centavos.
 *
 * - Text input with `inputmode="decimal"`, right-aligned tabular figures and a ₱ affix.
 * - On blur and Enter it parses the text with `parseMoney` and reformats it as `1,234.50`.
 *   On failure it keeps the typed text and shows the reason (in the enclosing
 *   <app-form-field> when there is one, else under the input); Enter is then blocked so an
 *   invalid amount is never submitted.
 * - Emits a bubbling `change` CustomEvent with `detail.centavos` (number or null) when the
 *   value changes; the inner input's native `change` never escapes.
 * - Form-associated (ElementInternals): FormData carries the centavos as a string, or no
 *   entry when empty; validity mirrors the error.
 */
import { emit } from '../core/events.js';
import { html } from '../core/html.js';
import { MoneyParseError, formatCentavos, parseMoney } from '../core/money.js';

const EMPTY_MESSAGE = new MoneyParseError('EMPTY').message;
let inputCount = 0;

/**
 * @param {string | null} text
 * @returns {number | null}
 */
function centavosAttribute(text) {
  if (text === null || text.trim() === '') return null;
  const n = Number(text);
  return Number.isSafeInteger(n) ? n : null;
}

/** @param {number} centavos */
function plain(centavos) {
  return formatCentavos(centavos).replace('₱', '');
}

export class AppMoneyInput extends HTMLElement {
  static formAssociated = true;
  static observedAttributes = ['value', 'required', 'min', 'max'];

  /** @type {ElementInternals | null} */
  #internals = null;
  /** @type {HTMLInputElement | null} */
  #input = null;
  /** @type {HTMLElement | null} */
  #ownError = null;
  /** @type {number | null} */
  #value = null;
  #fieldErrorSet = false;
  #errorMessage = '';

  constructor() {
    super();
    if (typeof this.attachInternals === 'function') this.#internals = this.attachInternals();
  }

  connectedCallback() {
    if (this.#input) return;
    const id = `app-money-${++inputCount}`;
    const fragment = html`<div class="input-group">
      <span class="affix" aria-hidden="true">₱</span>
      <input
        type="text"
        class="input input--money"
        id="${id}"
        inputmode="decimal"
        autocomplete="off"
        spellcheck="false"
      />
    </div>`;
    const input = /** @type {HTMLInputElement} */ (fragment.querySelector('input'));
    this.#input = input;
    this.append(fragment);

    input.addEventListener('blur', () => this.commit());
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' && !this.commit()) event.preventDefault();
    });
    // The host emits its own `change` with detail; the inner native one stays inside.
    input.addEventListener('change', (event) => event.stopPropagation());

    this.#syncRequired();
    this.#setValue(centavosAttribute(this.getAttribute('value')));
  }

  /**
   * @param {string} name
   * @param {string | null} _old
   * @param {string | null} next
   */
  attributeChangedCallback(name, _old, next) {
    if (!this.#input) return;
    if (name === 'value') this.#setValue(centavosAttribute(next));
    if (name === 'required') {
      this.#syncRequired();
      this.#updateValidity();
    }
  }

  /** Amount in centavos, or null when empty. */
  get value() {
    return this.#value;
  }

  /** @param {number | null} centavos */
  set value(centavos) {
    if (centavos !== null && !Number.isSafeInteger(centavos)) {
      throw new TypeError('app-money-input value must be a safe integer number of centavos or null');
    }
    this.#setValue(centavos);
  }

  get name() {
    return this.getAttribute('name') ?? '';
  }

  get form() {
    return this.#internals?.form ?? this.closest('form');
  }

  get validity() {
    return this.#internals?.validity;
  }

  get validationMessage() {
    return this.#internals?.validationMessage ?? this.#errorMessage;
  }

  /** @param {boolean} disabled */
  formDisabledCallback(disabled) {
    if (this.#input) this.#input.disabled = disabled;
  }

  formResetCallback() {
    this.#setValue(centavosAttribute(this.getAttribute('value')));
  }

  /**
   * Parses the typed text. Returns false (and shows the reason) when it is not a valid amount.
   * @returns {boolean}
   */
  commit() {
    const input = this.#input;
    if (!input) return true;
    const text = input.value;
    /** @type {number | null} */
    let centavos = null;
    if (text.trim() === '') {
      if (this.hasAttribute('required')) {
        this.#showError(EMPTY_MESSAGE);
        return false;
      }
    } else {
      try {
        centavos = parseMoney(text);
      } catch (error) {
        if (!(error instanceof MoneyParseError)) throw error;
        this.#showError(error.message);
        return false;
      }
      const min = centavosAttribute(this.getAttribute('min'));
      const max = centavosAttribute(this.getAttribute('max'));
      if (min !== null && centavos < min) {
        this.#showError(`Enter at least ${formatCentavos(min)}.`);
        return false;
      }
      if (max !== null && centavos > max) {
        this.#showError(`Enter at most ${formatCentavos(max)}.`);
        return false;
      }
    }
    const changed = centavos !== this.#value;
    this.#setValue(centavos);
    if (changed) emit(this, 'change', { centavos });
    return true;
  }

  /** @param {number | null} centavos */
  #setValue(centavos) {
    this.#value = centavos;
    if (this.#input) this.#input.value = centavos === null ? '' : plain(centavos);
    this.#internals?.setFormValue(centavos === null ? null : String(centavos));
    this.#clearError();
  }

  #syncRequired() {
    if (this.#input) this.#input.required = this.hasAttribute('required');
  }

  #updateValidity() {
    const internals = this.#internals;
    if (!internals || !this.#input) return;
    if (this.#errorMessage) internals.setValidity({ customError: true }, this.#errorMessage, this.#input);
    else if (this.#value === null && this.hasAttribute('required')) {
      internals.setValidity({ valueMissing: true }, EMPTY_MESSAGE, this.#input);
    } else internals.setValidity({});
  }

  /** @param {string} message */
  #showError(message) {
    const input = /** @type {HTMLInputElement} */ (this.#input);
    this.#errorMessage = message;
    const field = this.closest('app-form-field');
    if (field) {
      field.setAttribute('error', message);
      this.#fieldErrorSet = true;
    } else {
      const error = this.#errorElement();
      const text = /** @type {HTMLElement} */ (error.querySelector('.field__error-text'));
      text.textContent = message;
      error.hidden = false;
      const ids = (input.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
      if (!ids.includes(error.id)) input.setAttribute('aria-describedby', [...ids, error.id].join(' '));
      input.setAttribute('aria-invalid', 'true');
      input.classList.add('is-invalid');
    }
    this.#updateValidity();
  }

  #clearError() {
    this.#errorMessage = '';
    if (this.#fieldErrorSet) {
      this.closest('app-form-field')?.removeAttribute('error');
      this.#fieldErrorSet = false;
    }
    const error = this.#ownError;
    const input = this.#input;
    if (error && input && !error.hidden) {
      error.hidden = true;
      const ids = (input.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => id && id !== error.id);
      if (ids.length) input.setAttribute('aria-describedby', ids.join(' '));
      else input.removeAttribute('aria-describedby');
      input.removeAttribute('aria-invalid');
      input.classList.remove('is-invalid');
    }
    this.#updateValidity();
  }

  /** @returns {HTMLElement} */
  #errorElement() {
    if (!this.#ownError) {
      const fragment = html`<span class="field__error" id="${`${this.#input?.id}-error`}" hidden
        ><svg class="i i--sm" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg
        ><span class="field__error-text wrap-anywhere"></span
      ></span>`;
      this.#ownError = /** @type {HTMLElement} */ (fragment.firstElementChild);
      this.append(fragment);
    }
    return this.#ownError;
  }
}

if (!customElements.get('app-money-input')) customElements.define('app-money-input', AppMoneyInput);
