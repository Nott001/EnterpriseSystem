// @ts-check
/**
 * `confirm()`: a promise-based confirmation dialog built on <app-modal size="sm">.
 * Resolves `true` when the confirm button is pressed, `false` on Cancel, Close or Esc.
 * With `danger: true` the confirm button is red and focus starts on Cancel, so a stray
 * Enter never destroys anything.
 *
 *   if (await confirm({ title: 'Void this sale?', body: '…', confirmLabel: 'Void sale', danger: true })) { … }
 */
import { html } from '../core/html.js';
import './app-modal.js';

/**
 * @typedef {object} ConfirmOptions
 * @property {string} title
 * @property {string} body
 * @property {string} [confirmLabel] Verb-first, e.g. "Delete employee".
 * @property {string} [cancelLabel]
 * @property {boolean} [danger]
 */

/**
 * @param {ConfirmOptions} options
 * @returns {Promise<boolean>}
 */
export function confirm({ title, body, confirmLabel = 'Confirm', cancelLabel = 'Cancel', danger = false }) {
  const tone = danger ? 'btn--danger' : 'btn--primary';
  const fragment = html`<app-modal size="sm" heading="${title}">
    <p>${body}</p>
    <div slot="footer">
      <button type="button" class="btn btn--neutral" data-confirm="cancel">${cancelLabel}</button>
      <button type="button" class="btn ${tone}" data-confirm="ok">${confirmLabel}</button>
    </div>
  </app-modal>`;
  const modal = /** @type {import('./app-modal.js').AppModal} */ (fragment.firstElementChild);
  const cancel = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-confirm="cancel"]'));
  const ok = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-confirm="ok"]'));
  (danger ? cancel : ok).setAttribute('autofocus', '');

  return new Promise((resolve) => {
    cancel.addEventListener('click', () => modal.close('cancel'));
    ok.addEventListener('click', () => modal.close('confirm'));
    modal.addEventListener(
      'app-modal-close',
      (event) => {
        const { returnValue } = /** @type {CustomEvent<{ returnValue: string }>} */ (event).detail;
        modal.remove();
        resolve(returnValue === 'confirm');
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}
