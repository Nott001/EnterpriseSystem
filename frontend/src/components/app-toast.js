// @ts-check
/**
 * <app-toast>: the page's toast stack. It renders two live regions up front (screen readers
 * only announce changes to regions that already exist): `role="status"` (polite) for info,
 * success and warning, and `role="alert"` for danger. Toasts pause while hovered or focused.
 *
 *   import { toast } from './components/app-toast.js';
 *   toast.show({ message: 'Employee saved', tone: 'success' });
 */
import { html } from '../core/html.js';

/** @typedef {'info' | 'success' | 'warning' | 'danger'} ToastTone */
/** @typedef {{ message: string, tone?: ToastTone, timeout?: number }} ToastOptions */
/** @typedef {{ dismiss: () => void }} ToastHandle */

const ICONS = /** @type {const} */ ({
  info: 'i-info',
  success: 'i-check-circle',
  warning: 'i-alert',
  danger: 'i-alert',
});

export class AppToast extends HTMLElement {
  /** @type {HTMLElement | null} */
  #status = null;
  /** @type {HTMLElement | null} */
  #alert = null;

  connectedCallback() {
    if (this.#status) return;
    this.classList.add('toast-stack');
    const fragment = html`<div role="status" aria-live="polite"></div>
      <div role="alert"></div>`;
    this.#status = /** @type {HTMLElement} */ (fragment.children[0]);
    this.#alert = /** @type {HTMLElement} */ (fragment.children[1]);
    this.append(fragment);
  }

  /**
   * Shows a toast. `timeout: 0` keeps it until dismissed.
   * @param {ToastOptions} options
   * @returns {ToastHandle}
   */
  show({ message, tone = 'info', timeout = 5000 }) {
    this.connectedCallback();
    const safeTone = tone in ICONS ? tone : 'info';
    const fragment = html`<div class="toast toast--${safeTone}">
      <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#${ICONS[safeTone]}"></use></svg>
      <span class="toast__message wrap-anywhere">${message}</span>
      <button type="button" class="toast__close" aria-label="Dismiss">
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-x"></use></svg>
      </button>
    </div>`;
    const item = /** @type {HTMLElement} */ (fragment.firstElementChild);

    /** @type {ReturnType<typeof setTimeout> | undefined} */
    let timer;
    let remaining = timeout;
    let startedAt = 0;
    let hovered = false;
    let focused = false;

    const dismiss = () => {
      clearTimeout(timer);
      item.remove();
    };
    const start = () => {
      if (timeout <= 0 || hovered || focused || !item.isConnected) return;
      clearTimeout(timer);
      startedAt = Date.now();
      timer = setTimeout(dismiss, remaining);
    };
    const pause = () => {
      if (timeout <= 0 || timer === undefined) return;
      clearTimeout(timer);
      timer = undefined;
      remaining = Math.max(0, remaining - (Date.now() - startedAt));
    };

    item.addEventListener('mouseenter', () => {
      hovered = true;
      pause();
    });
    item.addEventListener('mouseleave', () => {
      hovered = false;
      start();
    });
    item.addEventListener('focusin', () => {
      focused = true;
      pause();
    });
    item.addEventListener('focusout', (event) => {
      const next = /** @type {FocusEvent} */ (event).relatedTarget;
      if (next instanceof Node && item.contains(next)) return;
      focused = false;
      start();
    });
    item.querySelector('.toast__close')?.addEventListener('click', dismiss);

    const region = safeTone === 'danger' ? this.#alert : this.#status;
    region?.append(item);
    start();
    return { dismiss };
  }
}

if (!customElements.get('app-toast')) customElements.define('app-toast', AppToast);

/**
 * Shows a toast on the page's `<app-toast>`, creating one at the end of `<body>` if needed.
 */
export const toast = {
  /**
   * @param {ToastOptions} options
   * @returns {ToastHandle}
   */
  show(options) {
    let host = /** @type {AppToast | null} */ (document.querySelector('app-toast'));
    if (!host) {
      host = /** @type {AppToast} */ (document.createElement('app-toast'));
      document.body.append(host);
    }
    return host.show(options);
  },
};
