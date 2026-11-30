// @ts-check
/**
 * Form helper (01 §6): submit handling, server error mapping (`errors[field]`) and the
 * dirty-state "unsaved changes" guard for page unload and route changes.
 *
 * Markup follows the design system: a `.field` wrapper holding the control and, optionally,
 * a `.field__error` element. Missing error elements are created next to the control.
 */
import { ApiError } from './errors.js';
import { BEFORE_NAVIGATE, on } from './events.js';
import { html } from './html.js';

const LEAVE_MESSAGE = 'You have unsaved changes. Leave this page?';

/** @typedef {HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | HTMLButtonElement} FieldElement */

/**
 * @typedef {object} FormBinding
 * @property {() => Record<string, FormDataEntryValue | FormDataEntryValue[]>} values Repeated names become arrays.
 * @property {(errorsByField: Record<string, string | string[]>) => string[]} setErrors Marks fields invalid,
 *   focuses the first one, and returns the keys that matched no field.
 * @property {() => void} clearErrors
 * @property {() => void} markClean
 * @property {() => void} destroy
 */

/** @param {string} key server key, e.g. `items.0.qty` */
function candidateNames(key) {
  const [head, ...rest] = key.split('.');
  return rest.length ? [key, head + rest.map((part) => `[${part}]`).join('')] : [key];
}

/** @param {Element} el */
function isField(el) {
  return (
    el instanceof HTMLInputElement ||
    el instanceof HTMLSelectElement ||
    el instanceof HTMLTextAreaElement ||
    el instanceof HTMLButtonElement
  );
}

/**
 * The form controls carrying `name`, in DOM order.
 * @param {HTMLFormElement} form
 * @param {string} name
 * @returns {FieldElement[]}
 */
function fieldsNamed(form, name) {
  const native = /** @type {FieldElement[]} */ (
    Array.from(form.elements).filter((el) => isField(el) && el.getAttribute('name') === name)
  );
  if (native.length) return native;
  // A named custom control (e.g. <app-money-input name="…">) marks the native control it renders.
  const inner = [];
  for (const host of form.querySelectorAll('[name]')) {
    if (isField(host) || host.getAttribute('name') !== name || !host.localName.includes('-')) continue;
    const control = host.querySelector('input, select, textarea');
    if (control) inner.push(/** @type {FieldElement} */ (control));
  }
  return inner;
}

let errorIdCounter = 0;

/**
 * @param {HTMLFormElement} form
 * @param {{ onSubmit: (values: Record<string, FormDataEntryValue | FormDataEntryValue[]>) => unknown, guard?: boolean }} options
 * @returns {FormBinding}
 */
export function bindForm(form, { onSubmit, guard = true }) {
  let dirty = false;
  let submitting = false;
  /** @type {Array<{ field: FieldElement, errorEl: HTMLElement, addedRef: boolean }>} */
  let marked = [];

  const values = () => {
    /** @type {Record<string, FormDataEntryValue | FormDataEntryValue[]>} */
    const out = {};
    for (const [name, value] of new FormData(form)) {
      const existing = out[name];
      if (existing === undefined) out[name] = value;
      else out[name] = Array.isArray(existing) ? [...existing, value] : [existing, value];
    }
    return out;
  };

  /** @param {FieldElement} field */
  const errorElementFor = (field) => {
    const wrapper = field.closest('.field');
    /** @type {HTMLElement | null} */
    let errorEl = wrapper ? wrapper.querySelector('.field__error') : null;
    if (!errorEl) {
      const fragment = html`<span class="field__error"
        ><svg class="i i--sm" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg
        ><span class="field__error-text"></span
      ></span>`;
      errorEl = /** @type {HTMLElement} */ (fragment.firstElementChild);
      if (wrapper) wrapper.append(errorEl);
      else field.after(errorEl);
    }
    if (!errorEl.id) errorEl.id = `field-error-${++errorIdCounter}`;
    return errorEl;
  };

  const clearErrors = () => {
    for (const { field, errorEl, addedRef } of marked) {
      field.removeAttribute('aria-invalid');
      field.classList.remove('is-invalid');
      if (addedRef) {
        const ids = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter((id) => id && id !== errorEl.id);
        if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
        else field.removeAttribute('aria-describedby');
      }
      const textEl = errorEl.querySelector('.field__error-text');
      (textEl ?? errorEl).replaceChildren();
      errorEl.hidden = true;
    }
    marked = [];
  };

  /** @param {Record<string, string | string[]>} errorsByField */
  const setErrors = (errorsByField) => {
    clearErrors();
    /** @type {string[]} */
    const unmatched = [];
    for (const [key, messages] of Object.entries(errorsByField)) {
      const name = candidateNames(key).find((candidate) => fieldsNamed(form, candidate).length > 0);
      if (!name) {
        unmatched.push(key);
        continue;
      }
      const text = (Array.isArray(messages) ? messages : [messages]).join(' ');
      // A radio group shares one message; every control in it is marked invalid.
      const fields = fieldsNamed(form, name);
      const errorEl = errorElementFor(fields[0]);
      const textEl = errorEl.querySelector('.field__error-text');
      (textEl ?? errorEl).replaceChildren(document.createTextNode(text));
      errorEl.hidden = false;
      for (const field of fields) {
        field.setAttribute('aria-invalid', 'true');
        field.classList.add('is-invalid');
        const ids = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
        const addedRef = !ids.includes(errorEl.id);
        if (addedRef) field.setAttribute('aria-describedby', [...ids, errorEl.id].join(' '));
        marked.push({ field, errorEl, addedRef });
      }
    }
    const firstInvalid = Array.from(form.elements).find(
      (el) => isField(el) && el.getAttribute('aria-invalid') === 'true',
    );
    if (firstInvalid instanceof HTMLElement) firstInvalid.focus();
    return unmatched;
  };

  const markClean = () => {
    dirty = false;
  };

  /** @param {SubmitEvent | Event} event */
  const onFormSubmit = async (event) => {
    event.preventDefault();
    if (submitting) return;
    submitting = true;
    form.setAttribute('aria-busy', 'true');
    clearErrors();
    try {
      await onSubmit(values());
      markClean();
    } catch (error) {
      const mapped =
        error instanceof ApiError && Object.keys(error.errors).length > 0
          ? Object.keys(error.errors).length - setErrors(error.errors).length
          : 0;
      // Errors that no field can show (network, 403, 409, 500…) are left to the caller.
      if (mapped === 0) throw error;
    } finally {
      submitting = false;
      form.removeAttribute('aria-busy');
    }
  };

  const onEdit = () => {
    dirty = true;
  };

  /** @param {BeforeUnloadEvent} event */
  const onBeforeUnload = (event) => {
    if (!dirty) return;
    event.preventDefault();
    // Older browsers need returnValue set to show the prompt.
    event.returnValue = '';
  };

  form.addEventListener('submit', onFormSubmit);
  form.addEventListener('input', onEdit);
  form.addEventListener('change', onEdit);
  /** @type {Array<() => void>} */
  const cleanups = [
    () => form.removeEventListener('submit', onFormSubmit),
    () => form.removeEventListener('input', onEdit),
    () => form.removeEventListener('change', onEdit),
  ];
  if (guard) {
    window.addEventListener('beforeunload', onBeforeUnload);
    cleanups.push(() => window.removeEventListener('beforeunload', onBeforeUnload));
    cleanups.push(
      on(window, BEFORE_NAVIGATE, (event) => {
        if (dirty && !window.confirm(LEAVE_MESSAGE)) event.preventDefault();
      }),
    );
  }

  return {
    values,
    setErrors,
    clearErrors,
    markClean,
    destroy() {
      for (const cleanup of cleanups) cleanup();
    },
  };
}
