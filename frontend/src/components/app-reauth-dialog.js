// @ts-check
/**
 * <app-reauth-dialog>: step-up re-authentication (AUTH-07). Asks for the password, or, after
 * "Use authenticator code", a 6-digit TOTP code, and posts it to `POST /auth/reauth`.
 *
 * - `open(): Promise<boolean>` resolves true after a 200, false when cancelled (Esc, Close,
 *   Cancel). A wrong password or code shows the error in the dialog and keeps it open.
 * - Focus is trapped by the native modal dialog inside `app-modal`.
 * - Properties: `api` (an api-client), `mfaEnrolled` (shows the code toggle).
 *
 * `requestReauth({ api, mfaEnrolled })` is the api-client `onReauthRequired` hook: it mounts one
 * dialog, shares it between requests that need step-up at the same time, and removes it after.
 */
import './app-modal.js';
import { ApiError } from '../core/errors.js';
import { html } from '../core/html.js';

/** @typedef {Pick<import('../core/api-client.js').ApiClient, 'post'>} ReauthApi */

let dialogCount = 0;

/** @param {unknown} error */
function messageFor(error) {
  if (!(error instanceof ApiError)) return 'Something went wrong. Try again.';
  if (error.code === 'AUTH_INVALID_CREDENTIALS') return 'That password is not correct.';
  if (error.code === 'AUTH_MFA_INVALID') return "That code didn't work. Check your authenticator app and try again.";
  if (error.status === 423) {
    const minutes = Math.max(1, Math.ceil((error.retryAfter ?? 60) / 60));
    return `Your account is locked. Try again in ${minutes} ${minutes === 1 ? 'minute' : 'minutes'}.`;
  }
  if (error.status === 422 && error.errors) {
    const first = Object.values(error.errors).flat()[0];
    if (first) return String(first);
  }
  return error.title;
}

export class AppReauthDialog extends HTMLElement {
  /** @type {ReauthApi | null} */
  api = null;
  mfaEnrolled = false;

  /** @type {import('./app-modal.js').AppModal | null} */
  #modal = null;
  /** @type {((ok: boolean) => void) | null} */
  #resolve = null;
  #useCode = false;
  #busy = false;

  connectedCallback() {
    if (this.#modal) return;
    const n = ++dialogCount;
    const fragment = html`<app-modal heading="Confirm it's you" size="sm">
      <form class="stack reauth" novalidate data-reauth-form>
        <p data-reauth-intro>For your security, enter your password to continue.</p>
        <div class="alert alert--danger" role="alert" data-reauth-error hidden>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
          <div data-reauth-error-text></div>
        </div>
        <div class="field" data-reauth-password>
          <label class="field__label" for="reauth-password-${n}">Password</label>
          <input
            class="input"
            id="reauth-password-${n}"
            name="password"
            type="password"
            autocomplete="current-password"
            required
          />
        </div>
        <div class="field" data-reauth-code hidden>
          <label class="field__label" for="reauth-code-${n}">Authenticator code</label>
          <input
            class="input"
            id="reauth-code-${n}"
            name="code"
            type="text"
            inputmode="numeric"
            autocomplete="one-time-code"
            pattern="[0-9]{6}"
            maxlength="6"
            aria-describedby="reauth-code-hint-${n}"
          />
          <span class="field__hint" id="reauth-code-hint-${n}">The 6-digit code from your authenticator app.</span>
        </div>
        <button type="button" class="btn btn--ghost" data-reauth-toggle hidden>Use authenticator code</button>
      </form>
      <div slot="footer" class="btn-row">
        <button type="button" class="btn btn--secondary" data-reauth-cancel>Cancel</button>
        <button type="submit" class="btn btn--primary" form="" data-reauth-submit>Confirm</button>
      </div>
    </app-modal>`;
    this.#modal = /** @type {import('./app-modal.js').AppModal} */ (fragment.firstElementChild);
    this.append(fragment);

    const form = this.#form();
    const submit = /** @type {HTMLButtonElement} */ (this.querySelector('[data-reauth-submit]'));
    // The footer button lives outside the form (app-modal moves it); link it by id.
    form.id = `reauth-form-${n}`;
    submit.setAttribute('form', form.id);

    form.addEventListener('submit', (event) => {
      event.preventDefault();
      void this.#submit();
    });
    this.querySelector('[data-reauth-toggle]')?.addEventListener('click', () => this.#setMode(!this.#useCode));
    this.querySelector('[data-reauth-cancel]')?.addEventListener('click', () => this.#modal?.close('cancel'));
    this.#modal.addEventListener('app-modal-close', () => this.#finish(false));
  }

  /**
   * Opens the dialog.
   * @returns {Promise<boolean>} true once the server accepted the password or code.
   */
  open() {
    this.connectedCallback();
    if (this.#resolve) return Promise.resolve(false);
    const promise = new Promise((resolve) => {
      this.#resolve = resolve;
    });
    const toggle = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-toggle]'));
    toggle.hidden = !this.mfaEnrolled;
    this.#form().reset();
    this.#setMode(false, false);
    this.#showError('');
    this.#modal?.open();
    return /** @type {Promise<boolean>} */ (promise);
  }

  /** @returns {HTMLFormElement} */
  #form() {
    return /** @type {HTMLFormElement} */ (this.querySelector('[data-reauth-form]'));
  }

  /** @returns {HTMLInputElement} */
  #activeInput() {
    const name = this.#useCode ? 'code' : 'password';
    return /** @type {HTMLInputElement} */ (this.querySelector(`input[name="${name}"]`));
  }

  /**
   * @param {boolean} useCode
   * @param {boolean} [focus]
   */
  #setMode(useCode, focus = true) {
    this.#useCode = useCode;
    const password = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-password]'));
    const code = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-code]'));
    password.hidden = useCode;
    code.hidden = !useCode;
    /** @type {HTMLInputElement} */ (password.querySelector('input')).required = !useCode;
    /** @type {HTMLInputElement} */ (code.querySelector('input')).required = useCode;
    const intro = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-intro]'));
    intro.textContent = useCode
      ? 'For your security, enter the code from your authenticator app to continue.'
      : 'For your security, enter your password to continue.';
    const toggle = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-toggle]'));
    toggle.textContent = useCode ? 'Use password' : 'Use authenticator code';
    this.#showError('');
    if (focus) this.#activeInput().focus();
  }

  /** @param {string} message */
  #showError(message) {
    const box = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-error]'));
    const text = /** @type {HTMLElement} */ (this.querySelector('[data-reauth-error-text]'));
    text.textContent = message;
    box.hidden = message === '';
    const input = this.#activeInput();
    if (message) input.setAttribute('aria-invalid', 'true');
    else for (const el of this.querySelectorAll('input')) el.removeAttribute('aria-invalid');
  }

  async #submit() {
    if (this.#busy) return;
    const input = this.#activeInput();
    const value = this.#useCode ? input.value.replace(/\s+/g, '') : input.value;
    if (value === '') {
      this.#showError(this.#useCode ? 'Enter the 6-digit code.' : 'Enter your password.');
      input.focus();
      return;
    }
    if (!this.api) throw new Error('<app-reauth-dialog> needs an api');
    this.#busy = true;
    this.#form().setAttribute('aria-busy', 'true');
    try {
      await this.api.post('/auth/reauth', this.#useCode ? { code: value } : { password: value }, {
        skipAuthHandler: true,
      });
      input.value = '';
      this.#finish(true);
    } catch (error) {
      input.value = '';
      this.#showError(messageFor(error));
      input.focus();
    } finally {
      this.#busy = false;
      this.#form().removeAttribute('aria-busy');
    }
  }

  /** @param {boolean} ok */
  #finish(ok) {
    const resolve = this.#resolve;
    if (!resolve) return;
    this.#resolve = null;
    for (const el of this.querySelectorAll('input')) /** @type {HTMLInputElement} */ (el).value = '';
    if (this.#modal?.isOpen) this.#modal.close(ok ? 'confirmed' : 'cancel');
    resolve(ok);
  }
}

if (!customElements.get('app-reauth-dialog')) customElements.define('app-reauth-dialog', AppReauthDialog);

/** @type {Promise<boolean> | null} */
let pending = null;

/**
 * The api-client `onReauthRequired` hook: one dialog at a time, shared by concurrent requests.
 * @param {{ api: ReauthApi, mfaEnrolled?: boolean, host?: HTMLElement }} options
 * @returns {Promise<boolean>}
 */
export function requestReauth({ api, mfaEnrolled = false, host = document.body }) {
  if (pending) return pending;
  const dialog = /** @type {AppReauthDialog} */ (document.createElement('app-reauth-dialog'));
  dialog.api = api;
  dialog.mfaEnrolled = mfaEnrolled;
  host.append(dialog);
  pending = dialog.open().finally(() => {
    pending = null;
    dialog.remove();
  });
  return pending;
}
