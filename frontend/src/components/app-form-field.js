// @ts-check
/**
 * <app-form-field label="…" hint="…" required error="…">: wraps one control (input, select,
 * textarea or <app-money-input>) in the design-system `.field` layout.
 *
 * - Renders the label (`for` wired to the control, generating an id when missing), the
 *   required marker (`*`, hidden from screen readers, plus visually hidden "required"),
 *   the hint and the error, both linked through `aria-describedby`.
 * - `error` set: the error shows, the control gets `aria-invalid="true"` and `.is-invalid`.
 * - The host carries the `.field` class and owns one `.field__error`, so `bindForm()`
 *   (core/forms.js) writes server errors into the same element.
 */
import { html } from '../core/html.js';

const CONTROL = 'input, select, textarea, app-money-input';
const NATIVE = 'input, select, textarea';
let fieldCount = 0;

export class AppFormField extends HTMLElement {
  static observedAttributes = ['label', 'hint', 'required', 'error'];

  /** @type {HTMLElement | null} */
  #control = null;
  /** @type {HTMLLabelElement | null} */
  #label = null;
  /** @type {HTMLElement | null} */
  #hint = null;
  /** @type {HTMLElement | null} */
  #error = null;
  #ids = { control: '', hint: '', error: '' };

  connectedCallback() {
    if (this.#label) return;
    const n = ++fieldCount;
    this.#ids = { control: `app-field-${n}`, hint: `app-field-${n}-hint`, error: `app-field-${n}-error` };
    this.classList.add('field');
    this.#control = /** @type {HTMLElement | null} */ (this.querySelector(CONTROL));

    const label = html`<label class="field__label"
      ><span class="field__label-text"></span><span class="req" aria-hidden="true">*</span
      ><span class="visually-hidden"> required</span></label
    >`;
    const extras = html`<span class="field__hint" id="${this.#ids.hint}"></span
      ><span class="field__error" id="${this.#ids.error}" hidden
        ><svg class="i i--sm" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg
        ><span class="field__error-text wrap-anywhere"></span
      ></span>`;
    this.#label = /** @type {HTMLLabelElement} */ (label.firstElementChild);
    this.#hint = /** @type {HTMLElement} */ (extras.children[0]);
    this.#error = /** @type {HTMLElement} */ (extras.children[1]);
    this.prepend(label);
    this.append(extras);
    this.#sync();
    // A custom control (app-money-input) renders its inner input when it connects, which
    // happens right after this element connects; wire it up once that has happened.
    if (this.#control && !this.#target()) queueMicrotask(() => this.#sync());
  }

  attributeChangedCallback() {
    this.#sync();
  }

  /**
   * The element that receives focus, the label and the ARIA state.
   * @returns {HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | null}
   */
  #target() {
    const control = this.#control;
    if (!control) return null;
    if (control.matches(NATIVE)) return /** @type {HTMLInputElement} */ (control);
    return control.querySelector(NATIVE);
  }

  #sync() {
    if (!this.#label || !this.#hint || !this.#error) return;
    const labelText = /** @type {HTMLElement} */ (this.#label.querySelector('.field__label-text'));
    labelText.textContent = this.getAttribute('label') ?? '';
    const required = this.hasAttribute('required');
    for (const el of this.#label.querySelectorAll('.req, .visually-hidden')) {
      /** @type {HTMLElement} */ (el).hidden = !required;
    }

    const hint = this.getAttribute('hint') ?? '';
    this.#hint.textContent = hint;
    this.#hint.hidden = hint === '';

    const error = this.getAttribute('error') ?? '';
    const errorText = /** @type {HTMLElement} */ (this.#error.querySelector('.field__error-text'));
    errorText.textContent = error;
    this.#error.hidden = error === '';

    if (this.#control && this.#control !== this.#target()) this.#control.toggleAttribute('required', required);
    const target = this.#target();
    if (!target) return;
    if (!target.id) target.id = this.#ids.control;
    this.#label.htmlFor = target.id;
    if (required) target.required = true;

    const own = [this.#ids.hint, this.#ids.error];
    const ids = (target.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => id && !own.includes(id));
    if (hint) ids.push(this.#ids.hint);
    if (error) ids.push(this.#ids.error);
    if (ids.length) target.setAttribute('aria-describedby', ids.join(' '));
    else target.removeAttribute('aria-describedby');

    if (error) target.setAttribute('aria-invalid', 'true');
    else target.removeAttribute('aria-invalid');
    target.classList.toggle('is-invalid', Boolean(error));
  }
}

if (!customElements.get('app-form-field')) customElements.define('app-form-field', AppFormField);
