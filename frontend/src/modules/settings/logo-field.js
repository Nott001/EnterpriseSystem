// @ts-check
/**
 * Company logo (spec 06 §2, VAL-05): the current logo from `GET /company/logo` (cache-busted by
 * `logo_key`), and, for `settings.manage`, a file picker and "Upload logo". The upload posts
 * multipart field `logo` to `/settings/company/logo`; the server re-encodes it to PNG.
 * Type and size are checked here first so a wrong file fails fast; the server decides.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { toast } from '../../components/app-toast.js';
import '../../components/app-form-field.js';

const MAX_BYTES = 5 * 1024 * 1024;
const TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);

/**
 * @typedef {object} LogoFieldOptions
 * @property {import('./raw-request.js').RawRequest} raw
 * @property {boolean} canManage
 * @property {(result: { values: Record<string, unknown>, etag: string | null }) => void} onUploaded
 */

/** @param {unknown} key */
export function logoUrl(key) {
  return `/api/v1/company/logo?v=${encodeURIComponent(String(key))}`;
}

/**
 * @param {LogoFieldOptions} options
 * @returns {{ element: HTMLElement, setKey: (key: unknown) => void }}
 */
export function createLogoField({ raw, canManage, onUploaded }) {
  const fragment = html`<section class="logo-field span-2" aria-labelledby="logo-field-title">
    <h3 class="form-section__title" id="logo-field-title">Logo</h3>
    <p class="form-section__desc">Shown on receipts and reports. JPEG, PNG or WebP, up to 5 MB.</p>
    <div class="logo-field__row">
      <div class="logo-field__preview" data-logo-box></div>
      ${
        canManage
          ? html`<div class="logo-field__controls">
              <app-form-field label="Logo file">
                <input class="input" type="file" name="logo" accept="image/jpeg,image/png,image/webp" />
              </app-form-field>
              <button type="button" class="btn btn--neutral" data-upload>
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-upload"></use></svg>
                <span>Upload logo</span>
              </button>
            </div>`
          : null
      }
    </div>
  </section>`;
  const element = /** @type {HTMLElement} */ (fragment.firstElementChild);
  const box = /** @type {HTMLElement} */ (element.querySelector('[data-logo-box]'));
  const fieldHost = /** @type {HTMLElement | null} */ (element.querySelector('app-form-field'));
  const input = /** @type {HTMLInputElement | null} */ (element.querySelector('input[type="file"]'));
  const button = /** @type {HTMLButtonElement | null} */ (element.querySelector('[data-upload]'));

  /** @param {unknown} key */
  const setKey = (key) => {
    if (key) {
      const img = html`<img data-logo-preview alt="Company logo" src="${logoUrl(key)}" />`;
      box.replaceChildren(img);
    } else {
      box.replaceChildren(html`<p class="text-muted">No logo yet</p>`);
    }
  };

  /** @param {string} message */
  const setError = (message) => {
    if (message) fieldHost?.setAttribute('error', message);
    else fieldHost?.removeAttribute('error');
  };

  input?.addEventListener('change', () => setError(''));
  button?.addEventListener('click', async () => {
    const file = input?.files?.[0];
    if (!file) {
      setError('Choose an image file first.');
      input?.focus();
      return;
    }
    if (!TYPES.has(file.type)) {
      setError('Choose a JPEG, PNG or WebP image.');
      input?.focus();
      return;
    }
    if (file.size > MAX_BYTES) {
      setError('Choose an image of 5 MB or less.');
      input?.focus();
      return;
    }
    setError('');
    const form = new FormData();
    form.append('logo', file);
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const response = await raw('POST', '/settings/company/logo', { body: form });
      const body = await response.json();
      const values = body?.data?.values ?? {};
      setKey(values.logo_key);
      if (input) input.value = '';
      onUploaded({ values, etag: response.headers.get('ETag') ?? body?.meta?.etag ?? null });
      toast.show({ message: 'Logo updated.', tone: 'success' });
    } catch (error) {
      const message =
        error instanceof ApiError
          ? (Object.values(error.errors).flat()[0] ?? error.detail ?? error.title)
          : 'Something went wrong. Try again.';
      setError(String(message));
      input?.focus();
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  });

  return { element, setKey };
}
