// @ts-check
/**
 * `/login/mfa`: the second sign-in step (ADR 018). A 6-digit authenticator code, or a recovery
 * code after "Use a recovery code". The pending login lives on the server, so a lost pending
 * session (any other 401) sends the user back to `/login`.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { safeNext } from '../../core/router.js';
import { continueAfterStatus } from './login-page.js';
import { alertBox, authLayout, genericMessage, resolveDeps } from './layout.js';

/** @typedef {import('./layout.js').AuthDeps} AuthDeps */

export const MFA_INVALID = "That code didn't work. Check your authenticator app and try again.";
const RECOVERY_INVALID = "That recovery code didn't work. Check it and try again.";

/**
 * @param {Partial<AuthDeps>} [overrides]
 * @returns {import('../../core/router.js').Page}
 */
export function createMfaPage(overrides) {
  return {
    title: 'Two-step verification',
    permission: null,
    render(container) {
      const deps = resolveDeps(overrides);
      const next = safeNext(new URLSearchParams(location.search).get('next'));
      const error = alertBox('danger');
      let recovery = false;

      const fragment = html`<form class="auth__form" novalidate>
        <div class="field">
          <label class="field__label" for="mfa-code">Authentication code</label>
          <input
            class="input auth__code"
            id="mfa-code"
            name="code"
            type="text"
            inputmode="numeric"
            autocomplete="one-time-code"
            pattern="[0-9]{6}"
            maxlength="6"
            spellcheck="false"
            required
            aria-describedby="mfa-code-hint"
          />
          <span class="field__hint" id="mfa-code-hint">Enter the 6-digit code from your authenticator app.</span>
        </div>
        <div class="field">
          <label class="check"
            ><input type="checkbox" name="remember_device" aria-describedby="mfa-remember-hint" /> Remember this device
            for 30 days</label
          >
          <span class="field__hint" id="mfa-remember-hint"
            >You'll still enter your password. Don't tick this on a shared computer.</span
          >
        </div>
        <button type="submit" class="btn btn--primary btn--lg btn--block">Verify</button>
        <button type="button" class="btn btn--ghost btn--block" data-mfa-toggle>Use a recovery code</button>
        <a class="btn btn--ghost btn--block" href="/login">Back to sign in</a>
      </form>`;
      const form = /** @type {HTMLFormElement} */ (fragment.firstElementChild);
      form.prepend(error.element);
      const input = /** @type {HTMLInputElement} */ (form.querySelector('[name="code"]'));
      const remember = /** @type {HTMLInputElement} */ (form.querySelector('[name="remember_device"]'));
      const label = /** @type {HTMLElement} */ (form.querySelector('label'));
      const hint = /** @type {HTMLElement} */ (form.querySelector('.field__hint'));
      const toggle = /** @type {HTMLButtonElement} */ (form.querySelector('[data-mfa-toggle]'));

      const setMode = (/** @type {boolean} */ useRecovery) => {
        recovery = useRecovery;
        input.value = '';
        input.removeAttribute('aria-invalid');
        error.hide();
        label.textContent = useRecovery ? 'Recovery code' : 'Authentication code';
        hint.textContent = useRecovery
          ? 'Enter one of the recovery codes you saved. Each code works once.'
          : 'Enter the 6-digit code from your authenticator app.';
        toggle.textContent = useRecovery ? 'Use an authenticator code' : 'Use a recovery code';
        if (useRecovery) {
          input.setAttribute('inputmode', 'text');
          input.setAttribute('autocomplete', 'off');
          input.removeAttribute('pattern');
          input.maxLength = 64;
        } else {
          input.setAttribute('inputmode', 'numeric');
          input.setAttribute('autocomplete', 'one-time-code');
          input.setAttribute('pattern', '[0-9]{6}');
          input.maxLength = 6;
        }
        input.focus();
      };
      toggle.addEventListener('click', () => setMode(!recovery));

      /** @param {string} message */
      const fail = (message) => {
        error.show(message);
        input.setAttribute('aria-invalid', 'true');
        input.focus();
      };

      let busy = false;
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        error.hide();
        const code = recovery ? input.value.trim() : input.value.replace(/\s+/g, '');
        if (!recovery && !/^\d{6}$/.test(code)) return fail('Enter the 6-digit code.');
        if (recovery && code === '') return fail('Enter a recovery code.');
        busy = true;
        form.setAttribute('aria-busy', 'true');
        try {
          const result = await deps.api.post(
            '/auth/mfa/verify',
            { code, remember_device: remember.checked },
            { skipAuthHandler: true },
          );
          input.value = '';
          await continueAfterStatus(deps, String(result.data?.status ?? 'ok'), next);
        } catch (err) {
          input.value = '';
          if (err instanceof ApiError && err.code === 'AUTH_MFA_INVALID') {
            fail(recovery ? RECOVERY_INVALID : MFA_INVALID);
          } else if (err instanceof ApiError && err.status === 401) {
            // The pending login expired or never existed: start again.
            await deps.navigate('/login?reason=expired', { replace: true });
          } else {
            fail(genericMessage(err));
          }
        } finally {
          busy = false;
          form.removeAttribute('aria-busy');
        }
      });

      container.replaceChildren(
        authLayout({
          title: 'Two-step verification',
          intro: 'Your account is protected with an authenticator app.',
          body: fragment,
        }),
      );
    },
    destroy() {},
  };
}

export default createMfaPage();
