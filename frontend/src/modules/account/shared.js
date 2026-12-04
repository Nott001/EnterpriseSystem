// @ts-check
/**
 * Shared building blocks for the My Account and user administration pages: formatting,
 * tags, form alerts, the "shown once" secret modal and the reason dialog.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';

/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

const GENERIC_ERROR = 'Something went wrong. Try again.';

/** @type {Intl.DateTimeFormat | undefined} */
let dateTimeFormat;

/**
 * An ISO 8601 UTC time shown in Asia/Manila (00 §4), or "—" when absent.
 * @param {string | null | undefined} iso
 */
export function formatDateTime(iso) {
  if (!iso) return '—';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '—';
  dateTimeFormat ??= new Intl.DateTimeFormat('en-PH', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Manila',
  });
  return dateTimeFormat.format(date);
}

/**
 * @param {string} label
 * @param {'green' | 'gray' | 'red' | 'amber' | 'blue'} tone
 */
export function tag(label, tone) {
  return html`<span class="tag tag--${tone}">${label}</span>`;
}

/** @param {string} status */
export function statusTag(status) {
  return status === 'active' ? tag('Active', 'green') : tag('Disabled', 'gray');
}

/** @param {boolean} enrolled */
export function mfaTag(enrolled) {
  return enrolled ? tag('On', 'green') : tag('Off', 'gray');
}

/** @param {Array<{ code: string, name: string }> | undefined} roles */
export function roleTags(roles) {
  if (!roles || roles.length === 0) return html`<span class="text-muted">No roles</span>`;
  return html`<span class="tag-list">${roles.map((r) => tag(r.name || r.code, 'blue'))}</span>`;
}

/** @param {string | null | undefined} name */
export function initials(name) {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
  const letters = parts.length > 1 ? [parts[0], parts[parts.length - 1]] : parts;
  return letters.map((p) => p[0].toUpperCase()).join('') || '?';
}

/**
 * A safe, user-facing message for any error.
 * @param {unknown} error
 */
export function errorText(error) {
  if (error instanceof ApiError) return error.detail || error.title || GENERIC_ERROR;
  return GENERIC_ERROR;
}

/**
 * Rewrites a coded 422 that names no field (e.g. `USERNAME_TAKEN`) into field errors that
 * `bindForm` can show; returns the error unchanged otherwise.
 * @param {unknown} error
 * @param {Record<string, string>} codeToField
 */
export function withFieldErrors(error, codeToField) {
  if (!(error instanceof ApiError) || Object.keys(error.errors).length > 0) return error;
  const field = codeToField[error.code];
  if (!field) return error;
  return new ApiError({
    status: error.status,
    code: error.code,
    title: error.title,
    detail: error.detail,
    errors: { [field]: [error.detail || error.title] },
    traceId: error.traceId,
  });
}

/** True when `bindForm` can show this error next to a field. */
/** @param {unknown} error */
export function isFieldError(error) {
  return error instanceof ApiError && Object.keys(error.errors).length > 0;
}

/**
 * The form-level error box: `role="alert"`, hidden until used, focusable for focus management.
 * @returns {DocumentFragment}
 */
export function formAlert() {
  return html`<div class="alert alert--danger" role="alert" tabindex="-1" data-form-alert hidden>
    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
    <span data-form-alert-text></span>
  </div>`;
}

/**
 * Shows `message` in a form alert and moves focus to it; an empty message hides it.
 * @param {HTMLElement | null} alert
 * @param {string} message
 */
export function showAlert(alert, message) {
  if (!alert) return;
  const text = alert.querySelector('[data-form-alert-text]') ?? alert;
  text.textContent = message;
  alert.hidden = message === '';
  if (message) alert.focus();
}

/**
 * Copies text to the clipboard and announces the result.
 * @param {string} text
 */
export async function copyText(text) {
  try {
    await navigator.clipboard.writeText(text);
    announce('Copied to the clipboard.');
    return true;
  } catch {
    announce("Couldn't copy. Select the text and copy it yourself.", 'assertive');
    return false;
  }
}

/**
 * Shows secrets (a one-time password, recovery codes) once in a modal with Copy and Done.
 * Resolves when the modal closes; the secrets are removed from the DOM.
 * @param {{ heading: string, intro: string, secrets: string[] }} options
 * @returns {Promise<void>}
 */
export function showSecrets({ heading, intro, secrets }) {
  const fragment = html`<app-modal size="sm" heading="${heading}">
    <p>${intro}</p>
    <p class="alert alert--warning">This is the only time it is shown. Store it somewhere safe now.</p>
    <ul class="secret-list" aria-label="${heading}">
      ${secrets.map((s) => html`<li class="num">${s}</li>`)}
    </ul>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-copy>
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-copy"></use></svg>Copy
      </button>
      <button type="button" class="btn btn--primary" data-done>Done</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  modal.querySelector('[data-copy]')?.addEventListener('click', () => void copyText(secrets.join('\n')));
  modal.querySelector('[data-done]')?.addEventListener('click', () => modal.close('done'));
  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      () => {
        modal.remove();
        resolve();
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}

/**
 * Asks for a required reason before a sensitive action. Resolves the trimmed reason, or
 * null on Cancel, Close or Esc. An empty reason shows an error and keeps the dialog open.
 * @param {{ title: string, body: string, confirmLabel: string, danger?: boolean }} options
 * @returns {Promise<string | null>}
 */
export function askReason({ title, body, confirmLabel, danger = false }) {
  const fragment = html`<app-modal size="sm" heading="${title}">
    <p>${body}</p>
    <app-form-field label="Reason" hint="Recorded in the audit log." required>
      <textarea class="textarea" name="reason" maxlength="500"></textarea>
    </app-form-field>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn ${danger ? 'btn--danger' : 'btn--primary'}" data-ok>${confirmLabel}</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const field = /** @type {HTMLElement} */ (modal.querySelector('app-form-field'));
  const textarea = /** @type {HTMLTextAreaElement} */ (modal.querySelector('textarea'));
  textarea.setAttribute('autofocus', '');
  let reason = '';
  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));
  modal.querySelector('[data-ok]')?.addEventListener('click', () => {
    reason = textarea.value.trim();
    if (!reason) {
      field.setAttribute('error', 'Enter a reason.');
      textarea.focus();
      return;
    }
    modal.close('confirm');
  });
  textarea.addEventListener('input', () => {
    if (textarea.value.trim()) field.removeAttribute('error');
  });
  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      (event) => {
        const { returnValue } = /** @type {CustomEvent<{ returnValue: string }>} */ (event).detail;
        modal.remove();
        resolve(returnValue === 'confirm' ? reason : null);
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}

/**
 * A short device description from a user agent, e.g. "Chrome on Windows".
 * @param {string | null | undefined} userAgent
 */
export function describeDevice(userAgent) {
  const ua = userAgent ?? '';
  if (!ua) return 'Unknown device';
  const browser = /Edg\//.test(ua)
    ? 'Edge'
    : /Firefox\//.test(ua)
      ? 'Firefox'
      : /Chrome\/|CriOS\//.test(ua)
        ? 'Chrome'
        : /Safari\//.test(ua)
          ? 'Safari'
          : 'Browser';
  const os = /iPad/.test(ua)
    ? 'iPad'
    : /iPhone/.test(ua)
      ? 'iPhone'
      : /Android/.test(ua)
        ? 'Android'
        : /Windows/.test(ua)
          ? 'Windows'
          : /Mac OS X|Macintosh/.test(ua)
            ? 'Mac'
            : /CrOS/.test(ua)
              ? 'ChromeOS'
              : /Linux/.test(ua)
                ? 'Linux'
                : '';
  return os ? `${browser} on ${os}` : browser;
}

/** Plain-language security events (the Spec 05 audit action list). */
/** @type {Record<string, string | Record<string, string>>} */
const ACTIVITY = {
  'auth.login': {
    success: 'Signed in',
    failed: 'Sign-in failed: wrong username or password',
    denied: 'Sign-in blocked while the account was locked',
  },
  'auth.mfa_verified': { success: 'Verified with an authenticator code', failed: 'Wrong authenticator code entered' },
  'auth.device_trusted': 'Remembered this device for 30 days',
  'auth.mfa_trusted_device': 'Signed in from a remembered device without a code',
  'auth.locked': 'Account locked after too many failed sign-ins',
  'auth.logout': 'Signed out',
  'auth.reauth': { success: 'Confirmed identity for a sensitive action', failed: 'Identity confirmation failed' },
  'password.changed': 'Password changed',
  'password.reset_requested': 'Password reset link requested',
  'password.reset': 'Password reset with a link',
  'mfa.enrolled': 'Two-step verification turned on',
  'mfa.disabled': 'Two-step verification turned off',
  'mfa.recovery_codes_regenerated': 'New recovery codes generated',
  'user.created': 'User account created',
  'user.updated': 'User account details changed',
  'user.roles_changed': 'User roles changed',
  'user.disabled': 'User account disabled',
  'user.enabled': 'User account enabled',
  'user.unlocked': 'User account unlocked',
  'user.mfa_reset': 'Two-step verification reset by an administrator',
  'user.password_reset_forced': 'Password change required by an administrator',
  'user.password_reset_one_time': 'Password reset to a one-time password by an administrator',
  'user.sessions_revoked': 'All sessions signed out by an administrator',
  'user.profile_updated': 'Display name changed',
  'user.avatar_changed': 'Profile picture changed',
  'user.avatar_removed': 'Profile picture removed',
  'session.revoked': 'Signed out of another device',
};

/**
 * @param {string} action
 * @param {string} outcome
 */
export function activityText(action, outcome) {
  const entry = ACTIVITY[action];
  if (typeof entry === 'string') return outcome === 'success' ? entry : `${entry} (${outcome})`;
  if (entry && entry[outcome]) return entry[outcome];
  if (entry?.success) return `${entry.success} (${outcome})`;
  return 'Security event';
}
