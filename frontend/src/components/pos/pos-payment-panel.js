// @ts-check
/**
 * <pos-payment-panel>: tender entry (spec 09 §2 step 9, design system §11 `.tender`).
 *
 * Set `view` = `{ due, methods, payments, summary, error, busy, canComplete }`:
 * - `due`: amount due in centavos, or null while the cart is empty or broken;
 * - `methods`: the profile's payment methods (CASH, CARD_EXTERNAL, EWALLET_EXTERNAL);
 * - `payments`: tenders already added (split payment);
 * - `summary`: the calculator's payment summary with the cash being typed, or null;
 * - `error`: the payment rule that blocks completion, as text, or null.
 *
 * Cash uses <pos-cash-keypad>; the cash typed there counts as the last tender and its change is computed
 * against the cart total (never accumulated here). Card payments take only the brand, the last 4 digits and
 * the approval code; e-wallets the provider and the reference (PCI: no card numbers).
 *
 * Events (bubbling): `pos-cash-change` `{ centavos }`, `pos-payment-add` `{ payment }`,
 * `pos-payment-remove` `{ index }`, `pos-complete` `{}`.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import { formatCentavos, parseMoney } from '../../core/money.js';
import { quickCash } from '../../modules/sales/register-model.js';
import '../app-form-field.js';
import './pos-cash-keypad.js';

/** @typedef {import('../../modules/sales/cart-store.js').Payment} Payment */
/** @typedef {import('../../modules/sales/calc/sale-calculator.js').PaymentSummary} PaymentSummary */
/** @typedef {import('./pos-cash-keypad.js').PosCashKeypad} PosCashKeypad */
/**
 * @typedef {{ due: number | null, methods: string[], payments: readonly Payment[], summary: PaymentSummary | null,
 *   error: string | null, busy: boolean, canComplete: boolean }} PaymentView
 */

export const METHOD_LABELS = /** @type {Record<string, string>} */ ({
  CASH: 'Cash',
  CARD_EXTERNAL: 'Card',
  EWALLET_EXTERNAL: 'E-wallet',
});
export const CARD_BRANDS = ['Visa', 'Mastercard', 'JCB', 'AmEx', 'Other'];
export const EWALLET_PROVIDERS = ['GCash', 'Maya', 'Other'];
const REFERENCE = /^[A-Za-z0-9-]{1,40}$/;

let panelCount = 0;

/** @param {Payment} p */
export function tenderText(p) {
  if (p.method === 'CARD_EXTERNAL')
    return `Card ${p.card_brand ?? ''}${p.card_last4 ? ` •••• ${p.card_last4}` : ''}`.trim();
  if (p.method === 'EWALLET_EXTERNAL') return `E-wallet ${p.provider ?? ''}`.trim();
  return 'Cash';
}

export class PosPaymentPanel extends HTMLElement {
  /** @type {PaymentView | null} */
  #view = null;
  #methodsKey = '';
  #method = 'CASH';
  #id = `pos-pay-${(panelCount += 1)}`;

  /** @param {PaymentView} view */
  set view(view) {
    this.#view = view;
    this.#update();
  }

  connectedCallback() {
    this.#update();
  }

  /** The cash keypad, for F4 and the page's keyboard handling. */
  get keypad() {
    return /** @type {PosCashKeypad | null} */ (this.querySelector('pos-cash-keypad'));
  }

  focusTender() {
    if (this.#method === 'CASH') this.keypad?.focus();
    else /** @type {HTMLElement | null} */ (this.querySelector('[name="amount"]'))?.focus();
  }

  resetEntry() {
    this.keypad?.clear();
    const form = this.querySelector('form');
    form?.reset();
  }

  #build() {
    const view = /** @type {PaymentView} */ (this.#view);
    const methods = view.methods.filter((m) => m in METHOD_LABELS);
    this.#methodsKey = methods.join(',');
    if (!methods.includes(this.#method)) this.#method = methods[0] ?? 'CASH';
    const headingId = `${this.#id}-h`;
    this.classList.add('tender');
    this.setAttribute('role', 'region');
    // aria-label, not aria-labelledby: Firefox crashes under axe with labelled-by regions (Spec 08 finding).
    this.setAttribute('aria-label', 'Payment');
    this.replaceChildren(
      html`<h2 class="cart__title" id="${headingId}">Payment</h2>
        ${
          methods.length > 1
            ? html`<div class="seg seg--block" role="group" aria-label="Payment method">
                ${methods.map(
                  (m) =>
                    html`<button type="button" class="seg__btn" data-method="${m}" aria-pressed="false">
                      ${METHOD_LABELS[m]}
                    </button>`,
                )}
              </div>`
            : null
        }
        <div data-cash>
          <pos-cash-keypad label="Cash received"></pos-cash-keypad>
        </div>
        <form class="stack stack--sm" data-noncash novalidate hidden>
          <app-form-field label="Amount" required>
            <input class="input" name="amount" inputmode="decimal" autocomplete="off" />
          </app-form-field>
          <app-form-field label="Card brand" data-card>
            <select class="select" name="card_brand">
              ${CARD_BRANDS.map((b) => html`<option value="${b}">${b}</option>`)}
            </select>
          </app-form-field>
          <app-form-field label="Last 4 digits" hint="Never the full card number." data-card>
            <input class="input" name="card_last4" inputmode="numeric" maxlength="4" autocomplete="off" />
          </app-form-field>
          <app-form-field label="Provider" data-wallet>
            <select class="select" name="provider">
              ${EWALLET_PROVIDERS.map((p) => html`<option value="${p}">${p}</option>`)}
            </select>
          </app-form-field>
          <app-form-field label="Approval or reference code" required>
            <input class="input" name="reference_no" maxlength="40" autocomplete="off" spellcheck="false" />
          </app-form-field>
          <button type="submit" class="btn btn--neutral" data-add>Add payment</button>
        </form>
        <ul class="tender__noncash" aria-label="Payments added" data-tenders></ul>
        <div class="change-due">
          <span class="tender__label" data-change-label>Change due</span>
          <span class="change-due__value" data-change>₱0.00</span>
        </div>
        <p class="alert alert--warning" data-pay-error hidden></p>
        <button type="button" class="btn btn--primary btn--xl btn--block" data-complete aria-keyshortcuts="F8">
          Complete sale
        </button>`,
    );

    this.addEventListener('click', (event) => {
      const button = /** @type {HTMLElement | null} */ (/** @type {HTMLElement} */ (event.target).closest('button'));
      if (!button) return;
      if (button.dataset.method) {
        this.#method = button.dataset.method;
        this.#update();
        this.focusTender();
      } else if (button.dataset.removeTender) {
        emit(this, 'pos-payment-remove', { index: Number(button.dataset.removeTender) });
      } else if (button.hasAttribute('data-complete')) {
        emit(this, 'pos-complete', {});
      }
    });
    this.addEventListener('pos-keypad-change', (event) => {
      event.stopPropagation();
      emit(this, 'pos-cash-change', { centavos: /** @type {CustomEvent} */ (event).detail.centavos });
    });
    const form = /** @type {HTMLFormElement} */ (this.querySelector('[data-noncash]'));
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      this.#addNonCash(form);
    });
  }

  /** @param {HTMLFormElement} form */
  #addNonCash(form) {
    const value = (/** @type {string} */ name) =>
      /** @type {HTMLInputElement} */ (form.elements.namedItem(name)).value.trim();
    /** @type {Record<string, string>} */
    const errors = {};
    let amount = 0;
    try {
      amount = parseMoney(value('amount'));
      if (amount < 1) errors.amount = 'Enter an amount above zero.';
    } catch {
      errors.amount = 'Enter an amount such as 150.00.';
    }
    const reference = value('reference_no');
    if (!REFERENCE.test(reference)) errors.reference_no = 'Use up to 40 letters, digits or dashes.';
    const card = this.#method === 'CARD_EXTERNAL';
    const last4 = card ? value('card_last4') : '';
    if (card && last4 !== '' && !/^\d{4}$/.test(last4)) errors.card_last4 = 'Enter exactly 4 digits.';
    for (const field of form.querySelectorAll('app-form-field')) field.removeAttribute('error');
    const names = Object.keys(errors);
    if (names.length > 0) {
      for (const name of names) {
        form.querySelector(`[name="${name}"]`)?.closest('app-form-field')?.setAttribute('error', errors[name]);
      }
      /** @type {HTMLElement | null} */ (form.querySelector(`[name="${names[0]}"]`))?.focus();
      return;
    }
    /** @type {Payment} */
    const payment = card
      ? {
          method: 'CARD_EXTERNAL',
          amount_centavos: amount,
          reference_no: reference,
          card_brand: value('card_brand'),
          card_last4: last4 || null,
        }
      : { method: 'EWALLET_EXTERNAL', amount_centavos: amount, reference_no: reference, provider: value('provider') };
    emit(this, 'pos-payment-add', { payment });
    form.reset();
  }

  #update() {
    const view = this.#view;
    if (!view || !this.isConnected) return;
    if (view.methods.filter((m) => m in METHOD_LABELS).join(',') !== this.#methodsKey || !this.firstElementChild)
      this.#build();
    const cash = this.#method === 'CASH';
    for (const b of this.querySelectorAll('[data-method]')) {
      b.setAttribute('aria-pressed', String(/** @type {HTMLElement} */ (b).dataset.method === this.#method));
    }
    /** @type {HTMLElement} */ (this.querySelector('[data-cash]')).hidden = !cash;
    const form = /** @type {HTMLFormElement} */ (this.querySelector('[data-noncash]'));
    form.hidden = cash;
    for (const el of form.querySelectorAll('[data-card]'))
      /** @type {HTMLElement} */ (el).hidden = this.#method !== 'CARD_EXTERNAL';
    for (const el of form.querySelectorAll('[data-wallet]'))
      /** @type {HTMLElement} */ (el).hidden = this.#method !== 'EWALLET_EXTERNAL';
    /** @type {HTMLElement} */ (form.querySelector('[data-add]')).textContent =
      `Add ${METHOD_LABELS[this.#method]?.toLowerCase() ?? ''} payment`;

    const noncash = view.payments.filter((p) => p.method !== 'CASH').reduce((s, p) => s + p.amount_centavos, 0);
    const remaining = view.due === null ? 0 : Math.max(0, view.due - noncash);
    const keypad = this.keypad;
    if (keypad) keypad.quick = quickCash(remaining);
    const amount = /** @type {HTMLInputElement} */ (form.elements.namedItem('amount'));
    amount.placeholder = remaining > 0 ? (remaining / 100).toFixed(2) : '0.00';
    if (amount.value === '' && document.activeElement !== amount && remaining > 0)
      amount.value = (remaining / 100).toFixed(2);

    const tenders = /** @type {HTMLElement} */ (this.querySelector('[data-tenders]'));
    tenders.replaceChildren(
      html`${view.payments.map(
        (p, i) =>
          html`<li>
            <span>${tenderText(p)}</span>
            <span>${formatCentavos(p.amount_centavos)}</span>
            <button
              type="button"
              class="btn btn--ghost btn--sm"
              data-remove-tender="${String(i)}"
              aria-label="${`Remove ${tenderText(p)} payment of ${formatCentavos(p.amount_centavos)}`}"
            >
              Remove
            </button>
          </li>`,
      )}`,
    );
    tenders.hidden = view.payments.length === 0;

    const change = /** @type {HTMLElement} */ (this.querySelector('[data-change]'));
    const changeLabel = /** @type {HTMLElement} */ (this.querySelector('[data-change-label]'));
    const summary = view.summary;
    if (summary) {
      changeLabel.textContent = 'Change due';
      change.textContent = formatCentavos(summary.change_centavos);
      change.classList.remove('is-short');
    } else {
      const paid = view.payments.reduce((s, p) => s + p.amount_centavos, 0) + (keypad?.value ?? 0);
      changeLabel.textContent = 'Still to pay';
      change.textContent = formatCentavos(Math.max(0, (view.due ?? 0) - paid));
      change.classList.toggle('is-short', (view.due ?? 0) > paid);
    }
    const error = /** @type {HTMLElement} */ (this.querySelector('[data-pay-error]'));
    error.textContent = view.error ?? '';
    error.hidden = !view.error;
    const complete = /** @type {HTMLButtonElement} */ (this.querySelector('[data-complete]'));
    complete.disabled = view.busy || !view.canComplete;
    complete.setAttribute('aria-busy', String(view.busy));
    complete.textContent = view.due === null ? 'Complete sale' : `Complete sale ${formatCentavos(view.due)}`;
  }
}

if (!customElements.get('pos-payment-panel')) customElements.define('pos-payment-panel', PosPaymentPanel);
