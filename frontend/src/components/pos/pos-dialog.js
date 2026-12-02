// @ts-check
/**
 * A modal form for the register's dialogs (discounts, modifiers, supervisor, shift close, sales lookup).
 *
 * `posDialog({ heading, fields, submitLabel, submit })` shows an <app-modal> holding a form. Submitting (Enter
 * or the primary button) calls `submit(form, ui)`: return a value to close with it, or `undefined` to stay open
 * (after showing errors through `ui.fieldError` / `ui.alert`). A thrown ApiError shows its field errors on the
 * matching `<app-form-field>`, or its message in the dialog's alert. Cancel, Esc and Close resolve null.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import '../app-modal.js';
import '../app-form-field.js';

/** @typedef {import('../app-modal.js').AppModal} AppModal */
/**
 * @typedef {object} DialogUi
 * @property {(name: string, message: string) => void} fieldError
 * @property {(message: string) => void} alert
 * @property {AppModal} modal
 */

/**
 * @param {unknown} error
 * @returns {string}
 */
export function problemText(error) {
  if (error instanceof ApiError) {
    if (error.status === 0) return 'The register is offline. Check the connection and try again.';
    return error.detail || error.title;
  }
  return 'Something went wrong. Try again.';
}

/**
 * @template T
 * @param {{ heading: string, fields: DocumentFragment, submitLabel?: string, size?: 'sm' | 'md' | 'lg',
 *   submit: (form: HTMLFormElement, ui: DialogUi) => T | undefined | Promise<T | undefined>,
 *   onOpen?: (form: HTMLFormElement, ui: DialogUi) => void, danger?: boolean, cancelLabel?: string | null }} options
 * @returns {Promise<T | null>}
 */
export function posDialog({
  heading,
  fields,
  submitLabel = 'Done',
  size = 'md',
  submit,
  onOpen,
  danger = false,
  cancelLabel = 'Cancel',
}) {
  const fragment = html`<app-modal size="${size}" heading="${heading}">
    <form class="stack" novalidate>
      <p class="alert alert--danger" role="alert" tabindex="-1" data-dialog-alert hidden></p>
      <div class="stack" data-fields></div>
      <button type="submit" hidden tabindex="-1" aria-hidden="true"></button>
    </form>
    <div slot="footer" class="btn-row">
      ${cancelLabel === null ? null : html`<button type="button" class="btn btn--neutral" data-cancel>${cancelLabel}</button>`}
      <button type="button" class="btn ${danger ? 'btn--danger' : 'btn--primary'}" data-submit>${submitLabel}</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('form'));
  const alert = /** @type {HTMLElement} */ (modal.querySelector('[data-dialog-alert]'));
  const button = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-submit]'));
  /** @type {HTMLElement} */ (form.querySelector('[data-fields]')).append(fields);

  /** @type {DialogUi} */
  const ui = {
    modal,
    fieldError(name, message) {
      const control = form.querySelector(`[name="${CSS.escape(name)}"]`);
      const field = control?.closest('app-form-field');
      if (field) {
        field.setAttribute('error', message);
        /** @type {HTMLElement} */ (control).focus();
      } else {
        ui.alert(message);
      }
    },
    alert(message) {
      alert.textContent = message;
      alert.hidden = false;
      alert.focus();
    },
  };

  /** @type {T | null} */
  let result = null;
  let busy = false;
  const run = async () => {
    if (busy) return;
    busy = true;
    button.disabled = true;
    alert.hidden = true;
    for (const f of form.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
    try {
      const value = await submit(form, ui);
      if (value !== undefined) {
        result = value;
        modal.close('confirm');
      }
    } catch (error) {
      const entries = error instanceof ApiError ? Object.entries(error.errors) : [];
      const matched = entries.filter(([name]) => form.querySelector(`[name="${CSS.escape(name)}"]`));
      if (matched.length > 0) {
        for (const [name, messages] of matched.reverse()) ui.fieldError(name, messages.join(' '));
      } else {
        ui.alert(problemText(error));
      }
    } finally {
      busy = false;
      button.disabled = false;
    }
  };
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    void run();
  });
  button.addEventListener('click', () => void run());
  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));

  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      () => {
        modal.remove();
        resolve(result);
      },
      { once: true },
    );
    document.body.append(modal);
    onOpen?.(form, ui);
    modal.open();
  });
}

/**
 * The trimmed value of a named control.
 * @param {HTMLFormElement} form
 * @param {string} name
 */
export function field(form, name) {
  const control = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name));
  return control ? control.value.trim() : '';
}
