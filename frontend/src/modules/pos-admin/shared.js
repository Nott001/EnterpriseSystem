// @ts-check
/**
 * Labels, small renderers and dialogs shared by the POS admin pages (spec 08).
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';
import '../../components/app-modal.js';
import { tag } from '../account/shared.js';

export { errorText, formAlert, showAlert, formatDateTime } from '../account/shared.js';
import { errorText } from '../account/shared.js';

/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */
/** @typedef {import('../../components/pos/pos-tile.js').PosTileModel} PosTileModel */

export const MANAGE = 'catalog.manage';

/** @type {Record<string, string>} */
export const PAYMENT_METHODS = {
  CASH: 'Cash',
  CARD_EXTERNAL: 'Card (external terminal)',
  EWALLET_EXTERNAL: 'E-wallet (external)',
};

/** @type {Record<string, string>} */
export const TAX_MODES = { none: 'No VAT', vat_inclusive: 'Prices include VAT' };

/** @type {Record<string, string>} */
export const FIELD_TYPES = { text: 'Text', number: 'Whole number', select: 'Choice list', boolean: 'Yes / no' };

/** @type {Record<string, string>} */
export const TEXT_FORMATS = {
  none: 'Any text',
  digits: 'Digits only',
  alphanumeric: 'Letters and digits',
  isbn: 'ISBN',
};

/** @type {Record<string, string>} */
export const DISCOUNT_KINDS = {
  percent_line: 'Percent off the line',
  statutory_senior_pwd: 'Senior / PWD (statutory)',
};

/** Rates are parts per million; 300000 → "30%". @param {number} ppm */
export function percentText(ppm) {
  const value = ppm / 10000;
  return `${Number.isInteger(value) ? value : value.toFixed(2).replace(/0+$/, '')}%`;
}

/** "30" or "12.5" → ppm; null when not a percentage from 0 to 100 with at most 4 decimals. @param {string} text */
export function parsePercent(text) {
  const trimmed = text.trim().replace(/%$/, '');
  if (!/^\d{1,3}(\.\d{1,4})?$/.test(trimmed)) return null;
  const ppm = Math.round(Number(trimmed) * 10000);
  return ppm >= 0 && ppm <= 1000000 ? ppm : null;
}

/** @param {boolean} active */
export function activeTag(active) {
  return active ? tag('Active', 'green') : tag('Inactive', 'gray');
}

/** @param {{ status: string, published_version: number | null, has_unpublished_changes?: boolean }} profile */
export function profileTags(profile) {
  return html`${profile.status === 'archived' ? tag('Archived', 'gray') : null}
  ${profile.published_version === null ? tag('Never published', 'amber') : tag(`Version ${profile.published_version}`, 'blue')}
  ${profile.published_version !== null && profile.has_unpublished_changes ? tag('Unpublished changes', 'amber') : null}`;
}

/** @param {number} centavos */
export function money(centavos) {
  return formatCentavos(centavos);
}

/** @param {string} productId @param {160 | 480} [size] */
export function productImageUrl(productId, size = 160) {
  return `/api/v1/catalog/products/${encodeURIComponent(productId)}/image?size=${size}`;
}

/**
 * A draft placement (`GET /catalog/profiles/{id}/pages` item) as a tile.
 * @param {any} item
 * @param {any[]} schema The profile's attribute_schema.
 * @returns {PosTileModel}
 */
export function tileFromPlacement(item, schema) {
  const product = item.product ?? {};
  const captions = (schema ?? [])
    .filter((f) => f.show_on_tile)
    .map((f) => attributeText(f, item.attributes?.[f.key]))
    .filter(Boolean);
  return {
    id: product.id,
    name: product.name ?? '',
    priceCentavos: item.price_override_centavos ?? product.base_price_centavos ?? 0,
    color: item.tile_color ?? null,
    imageUrl: product.has_image ? productImageUrl(product.id) : null,
    captions,
    badge: product.type === 'bundle' ? 'Bundle' : null,
    disabled: product.active === false,
    note: product.active === false ? 'archived product' : null,
  };
}

/** @param {any} field @param {unknown} value */
export function attributeText(field, value) {
  if (value === null || value === undefined || value === '') return '';
  if (field.type === 'boolean') return value ? field.label : '';
  return String(value);
}

/**
 * The product's price in this placement as text, with the override noted.
 * @param {any} item
 */
export function placementPrice(item) {
  const base = item.product?.base_price_centavos ?? 0;
  return item.price_override_centavos === null || item.price_override_centavos === undefined
    ? money(base)
    : `${money(item.price_override_centavos)} (library ${money(base)})`;
}

/**
 * A modal form dialog. `fields` is the form content; `collect(form)` returns the body or a map of client-side
 * errors (`{ errors }`); `save(body)` performs the request. Server field errors land on the
 * <app-form-field> whose control has that `name`; anything else shows in the dialog's alert.
 * Resolves with what `save` returned, or null when cancelled.
 *
 * @template T
 * @param {{ heading: string, fields: DocumentFragment, saveLabel?: string, size?: 'sm' | 'md' | 'lg',
 *   collect: (form: HTMLFormElement) => { body: Record<string, unknown> } | { errors: Record<string, string> } | null,
 *   save: (body: Record<string, unknown>) => Promise<T>, onOpen?: (form: HTMLFormElement) => void }} options
 * @returns {Promise<T | null>}
 */
export function formDialog({ heading, fields, saveLabel = 'Save', size = 'md', collect, save, onOpen }) {
  const fragment = html`<app-modal size="${size}" heading="${heading}">
    <form class="stack" novalidate>
      <p class="alert alert--danger" role="alert" tabindex="-1" data-dialog-alert hidden></p>
      <div class="stack" data-fields></div>
      <button type="submit" hidden tabindex="-1" aria-hidden="true"></button>
    </form>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--primary" data-save>${saveLabel}</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('form'));
  const alert = /** @type {HTMLElement} */ (modal.querySelector('[data-dialog-alert]'));
  const saveButton = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-save]'));
  /** @type {HTMLElement} */ (form.querySelector('[data-fields]')).append(fields);

  /** @type {any} */
  let saved = null;
  /** @param {Record<string, string | string[]>} errors */
  const showErrors = (errors) => {
    const unmatched = [];
    let first = /** @type {HTMLElement | null} */ (null);
    for (const [key, messages] of Object.entries(errors)) {
      const control = form.querySelector(`[name="${CSS.escape(key)}"]`);
      const field = control?.closest('app-form-field');
      const text = Array.isArray(messages) ? messages.join(' ') : messages;
      if (field) {
        field.setAttribute('error', text);
        first ??= /** @type {HTMLElement} */ (control);
      } else {
        unmatched.push(text);
      }
    }
    if (unmatched.length) {
      alert.textContent = unmatched.join(' ');
      alert.hidden = false;
      alert.focus();
    } else {
      first?.focus();
    }
  };
  const submit = async () => {
    alert.hidden = true;
    for (const f of form.querySelectorAll('app-form-field[error]')) f.removeAttribute('error');
    const result = collect(form);
    if (result === null) {
      modal.close('cancel');
      return;
    }
    if ('errors' in result) {
      showErrors(result.errors);
      return;
    }
    saveButton.disabled = true;
    try {
      saved = await save(result.body);
      modal.close('confirm');
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) showErrors(error.errors);
      else {
        alert.textContent = errorText(error);
        alert.hidden = false;
        alert.focus();
      }
    } finally {
      saveButton.disabled = false;
    }
  };
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    void submit();
  });
  saveButton.addEventListener('click', () => void submit());
  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));

  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      () => {
        modal.remove();
        resolve(saved);
      },
      { once: true },
    );
    document.body.append(modal);
    onOpen?.(form);
    modal.open();
  });
}

/**
 * The value of a named control in a form.
 * @param {HTMLFormElement} form
 * @param {string} name
 */
export function valueOf(form, name) {
  const el = /** @type {HTMLInputElement | null} */ (form.elements.namedItem(name));
  return el ? el.value.trim() : '';
}

/**
 * Reads an <app-money-input> (its form value is centavos as a string) as a number, or null when empty.
 * @param {HTMLFormElement} form
 * @param {string} name
 */
export function centavosOf(form, name) {
  const raw = new FormData(form).get(name);
  if (raw === null || raw === '') return null;
  const n = Number(raw);
  return Number.isSafeInteger(n) ? n : null;
}

/** A page heading row with a title and actions. @param {string} title @param {DocumentFragment | null} [actions] */
export function pageHead(title, actions = null) {
  return html`<div class="page-head">
    <h1 class="page-head__title">${title}</h1>
    <div class="page-head__actions">${actions}</div>
  </div>`;
}
