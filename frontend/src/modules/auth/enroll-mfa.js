// @ts-check
/**
 * MFA enrollment (spec 05 §3, ADR 017), shared by `/login/enroll-mfa` and My Account:
 *
 * 1. `POST /me/mfa/setup` → `{ secret, otpauth_uri }`.
 * 2. The QR code is drawn client-side: the lazily loaded `uqr` encodes the URI into a module
 *    matrix, rendered as SVG `rect`s with `document.createElementNS` (never an HTML string),
 *    with a text alternative. The setup key is shown as text in groups of four.
 * 3. The user confirms a 6-digit code: `POST /me/mfa/confirm` → `{ recovery_codes }`.
 * 4. The recovery codes are shown once, with "Copy" and "Download as text". "Continue" stays
 *    disabled until "I saved these codes" is ticked; it calls `onDone()`. `destroy()` wipes them.
 *
 * Headings are h2: mount it under the page's h1.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { alertBox, genericMessage } from './layout.js';

const SVG_NS = 'http://www.w3.org/2000/svg';
export const MFA_CODE_INVALID = "That code didn't work. Check the time on your phone and try again with a new code.";

/**
 * @typedef {object} MfaEnrollmentOptions
 * @property {Pick<import('../../core/api-client.js').ApiClient, 'post'>} api
 * @property {() => void | Promise<void>} onDone Called after the user saved the recovery codes.
 * @property {() => void} [onCancel] Shows a "Cancel" button on the first two steps when given.
 * @property {() => Promise<{ encode: typeof import('uqr').encode }>} [loadQr] Test hook; defaults to `import('uqr')`.
 */

/**
 * Groups a base32 secret in fours: `JBSW Y3DP EHPK 3PXP`.
 * @param {string} secret
 */
export function groupKey(secret) {
  return (
    secret
      .replace(/\s+/g, '')
      .toUpperCase()
      .match(/.{1,4}/g) ?? []
  ).join(' ');
}

/**
 * Draws a QR module matrix as an SVG of `rect`s (one per horizontal run of dark modules).
 * @param {boolean[][]} matrix
 * @param {string} label text alternative
 * @returns {SVGSVGElement}
 */
export function qrSvg(matrix, label) {
  const size = matrix.length;
  const svg = /** @type {SVGSVGElement} */ (document.createElementNS(SVG_NS, 'svg'));
  svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
  svg.setAttribute('role', 'img');
  svg.setAttribute('aria-label', label);
  svg.setAttribute('shape-rendering', 'crispEdges');
  svg.setAttribute('class', 'mfa-qr__svg');
  const title = document.createElementNS(SVG_NS, 'title');
  title.textContent = label;
  svg.append(title);
  const background = document.createElementNS(SVG_NS, 'rect');
  background.setAttribute('width', String(size));
  background.setAttribute('height', String(size));
  background.setAttribute('class', 'mfa-qr__light');
  svg.append(background);
  for (let y = 0; y < size; y++) {
    const row = matrix[y];
    let x = 0;
    while (x < size) {
      if (!row[x]) {
        x++;
        continue;
      }
      const start = x;
      while (x < size && row[x]) x++;
      const rect = document.createElementNS(SVG_NS, 'rect');
      rect.setAttribute('x', String(start));
      rect.setAttribute('y', String(y));
      rect.setAttribute('width', String(x - start));
      rect.setAttribute('height', '1');
      rect.setAttribute('class', 'mfa-qr__dark');
      svg.append(rect);
    }
  }
  return svg;
}

/** @param {unknown} error */
function setupMessage(error) {
  if (error instanceof ApiError && error.code === 'MFA_ALREADY_ENROLLED') {
    return 'Two-step verification is already set up for this account.';
  }
  return genericMessage(error);
}

/** @param {HTMLElement} heading */
function focusHeading(heading) {
  heading.tabIndex = -1;
  heading.focus();
}

/**
 * Mounts the enrollment flow into `container` (replacing its children).
 * @param {HTMLElement} container
 * @param {MfaEnrollmentOptions} options
 * @returns {{ destroy: () => void }}
 */
export function mountMfaEnrollment(container, { api, onDone, onCancel, loadQr = () => import('uqr') }) {
  let destroyed = false;
  let transitions = 0;
  /**
   * Moves focus to the new step's heading, except on the first step when focus is elsewhere on
   * the page (the router has just focused the page h1).
   */
  const focusStep = () => {
    const heading = /** @type {HTMLElement | null} */ (container.querySelector('h2'));
    const active = document.activeElement;
    const focusLost = !active || active === document.body || container.contains(active);
    if (heading && (transitions++ > 0 || focusLost)) focusHeading(heading);
  };
  /** @type {string[]} */
  let codes = [];

  const cancelButton = () => {
    if (!onCancel) return null;
    const fragment = html`<button type="button" class="btn btn--ghost btn--block">Cancel</button>`;
    fragment.firstElementChild?.addEventListener('click', () => onCancel());
    return fragment;
  };

  const showLoading = () => {
    container.replaceChildren(
      html`<section class="mfa-enroll">
        <p class="mfa-enroll__status" role="status">Preparing your setup key…</p>
      </section>`,
    );
  };

  /** @param {unknown} error */
  const showSetupError = (error) => {
    const alert = alertBox('danger');
    alert.show(setupMessage(error));
    const fragment = html`<section class="mfa-enroll stack">
      <h2 class="mfa-enroll__title">Set up your authenticator app</h2>
      ${alert.element}
      <button type="button" class="btn btn--primary btn--block" data-mfa-retry>Try again</button>
      ${cancelButton()}
    </section>`;
    fragment.querySelector('[data-mfa-retry]')?.addEventListener('click', () => void start());
    container.replaceChildren(fragment);
    focusStep();
  };

  /**
   * @param {string} secret
   * @param {string} uri
   */
  const showSetup = async (secret, uri) => {
    const qrBox = html`<div class="mfa-qr"><p class="mfa-enroll__status" role="status">Drawing the QR code…</p></div>`;
    const error = alertBox('danger');
    const fragment = html`<section class="mfa-enroll stack">
      <h2 class="mfa-enroll__title">Set up your authenticator app</h2>
      <ol class="mfa-enroll__steps">
        <li>Install an authenticator app on your phone, if you don't have one.</li>
        <li>In the app, add an account and scan this QR code, or type the setup key.</li>
        <li>Enter the 6-digit code the app shows.</li>
      </ol>
      ${qrBox}
      <div class="mfa-key">
        <p class="mfa-key__label" id="mfa-key-label">Setup key</p>
        <p class="mfa-key__value" aria-labelledby="mfa-key-label">${groupKey(secret)}</p>
      </div>
      <form class="auth__form" novalidate>
        <div class="field">
          <label class="field__label" for="mfa-confirm-code">6-digit code</label>
          <input
            class="input auth__code"
            id="mfa-confirm-code"
            name="code"
            type="text"
            inputmode="numeric"
            autocomplete="one-time-code"
            pattern="[0-9]{6}"
            maxlength="6"
            spellcheck="false"
            required
          />
        </div>
        <button type="submit" class="btn btn--primary btn--lg btn--block">Verify and turn on</button>
        ${cancelButton()}
      </form>
    </section>`;
    const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));
    form.prepend(error.element);
    const input = /** @type {HTMLInputElement} */ (form.querySelector('input'));
    const qrHost = /** @type {HTMLElement} */ (fragment.querySelector('.mfa-qr'));
    container.replaceChildren(fragment);
    focusStep();

    let busy = false;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (busy) return;
      error.hide();
      const code = input.value.replace(/\s+/g, '');
      if (!/^\d{6}$/.test(code)) {
        error.show('Enter the 6-digit code from your authenticator app.');
        input.setAttribute('aria-invalid', 'true');
        input.focus();
        return;
      }
      busy = true;
      form.setAttribute('aria-busy', 'true');
      try {
        const result = await api.post('/me/mfa/confirm', { code });
        const received = Array.isArray(result.data?.recovery_codes) ? result.data.recovery_codes : [];
        if (!destroyed) showCodes(received.map(String));
      } catch (err) {
        input.value = '';
        error.show(err instanceof ApiError && err.code === 'AUTH_MFA_INVALID' ? MFA_CODE_INVALID : genericMessage(err));
        input.setAttribute('aria-invalid', 'true');
        input.focus();
      } finally {
        busy = false;
        form.removeAttribute('aria-busy');
      }
    });

    try {
      const { encode } = await loadQr();
      if (destroyed) return;
      const matrix = encode(uri, { ecc: 'M', border: 2 }).data;
      qrHost.replaceChildren(
        qrSvg(matrix, 'QR code for your authenticator app. If you cannot scan it, type the setup key shown below.'),
      );
    } catch {
      qrHost.replaceChildren(
        html`<p class="mfa-enroll__status">
          The QR code could not be drawn. Type the setup key into your app instead.
        </p>`,
      );
    }
  };

  /** @param {string[]} received */
  const showCodes = (received) => {
    codes = received;
    const text = () =>
      ['Recovery codes. Each code works once. Keep them somewhere safe.', '', ...codes].join('\n') + '\n';
    const fragment = html`<section class="mfa-enroll stack">
      <h2 class="mfa-enroll__title">Save your recovery codes</h2>
      <div class="alert alert--warning">
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
        <div>
          If you lose your phone, a recovery code lets you sign in. Each code works once.
          <strong>This is the only time they are shown.</strong>
        </div>
      </div>
      <ol class="recovery-codes" aria-label="Recovery codes">
        ${codes.map((code) => html`<li class="recovery-codes__item">${code}</li>`)}
      </ol>
      <div class="btn-row">
        <button type="button" class="btn btn--secondary" data-codes-copy>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-copy"></use></svg>Copy
        </button>
        <button type="button" class="btn btn--secondary" data-codes-download>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-download"></use></svg>Download as
          text
        </button>
      </div>
      <label class="check"><input type="checkbox" data-codes-saved /> I saved these codes</label>
      <button type="button" class="btn btn--primary btn--lg btn--block" data-codes-continue disabled>Continue</button>
    </section>`;
    const saved = /** @type {HTMLInputElement} */ (fragment.querySelector('[data-codes-saved]'));
    const next = /** @type {HTMLButtonElement} */ (fragment.querySelector('[data-codes-continue]'));
    saved.addEventListener('change', () => {
      next.disabled = !saved.checked;
    });
    fragment.querySelector('[data-codes-copy]')?.addEventListener('click', async () => {
      try {
        if (!navigator.clipboard) throw new Error('no clipboard');
        await navigator.clipboard.writeText(text());
        announce('Recovery codes copied.');
      } catch {
        announce('Copying is not available here. Use "Download as text" instead.', 'assertive');
      }
    });
    fragment.querySelector('[data-codes-download]')?.addEventListener('click', () => {
      const url = URL.createObjectURL(new Blob([text()], { type: 'text/plain' }));
      const link = document.createElement('a');
      link.href = url;
      link.download = 'recovery-codes.txt';
      link.hidden = true;
      document.body.append(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 0);
    });
    next.addEventListener('click', async () => {
      if (!saved.checked) return;
      next.disabled = true;
      wipe();
      await onDone();
    });
    container.replaceChildren(fragment);
    focusStep();
  };

  const wipe = () => {
    codes = [];
    for (const item of container.querySelectorAll('.recovery-codes__item')) item.textContent = '';
  };

  const start = async () => {
    showLoading();
    try {
      const result = await api.post('/me/mfa/setup');
      if (destroyed) return;
      const secret = String(result.data?.secret ?? '');
      const uri = String(result.data?.otpauth_uri ?? '');
      if (!secret || !uri.startsWith('otpauth://')) throw new Error('Unexpected setup answer');
      await showSetup(secret, uri);
    } catch (error) {
      if (!destroyed) showSetupError(error);
    }
  };

  void start();

  return {
    destroy() {
      destroyed = true;
      wipe();
      container.replaceChildren();
    },
  };
}
