// @ts-check
/**
 * <pos-cart-line>: one line of the current sale (design system §11 `.cart-line`). Set `line` (cart-store CartLine)
 * and `priced` (the calculator's PricedLine, or null while the cart has an error).
 *
 * Shows the name, modifiers, unit price, discount (green, with a minus sign) and line total; a qty stepper whose
 * middle is a text field (typing "12" gives 12, applied on Enter or leaving the field); Discount and Remove.
 * The structure is built once and updated in place, so focus stays on the control the cashier used.
 *
 * Events (bubbling): `pos-line-qty` `{ key, qty }` (qty may be invalid; the store rejects it),
 * `pos-line-remove` `{ key }`, `pos-line-discount` `{ key }`.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';

/** @typedef {import('../../modules/sales/cart-store.js').CartLine} CartLine */
/** @typedef {import('../../modules/sales/calc/sale-calculator.js').PricedLine} PricedLine */

export class PosCartLine extends HTMLElement {
  /** @type {CartLine | null} */
  #line = null;
  /** @type {PricedLine | null} */
  #priced = null;
  #built = false;

  /** @param {CartLine} line */
  set line(line) {
    this.#line = line;
    this.#update();
  }

  get line() {
    return /** @type {CartLine} */ (this.#line);
  }

  /** @param {PricedLine | null} priced */
  set priced(priced) {
    this.#priced = priced;
    this.#update();
  }

  connectedCallback() {
    this.#update();
  }

  #build() {
    this.classList.add('cart-line');
    this.setAttribute('role', 'listitem');
    this.replaceChildren(
      html`<div>
          <div class="cart-line__name" data-name></div>
          <div class="cart-line__unit" data-unit></div>
          <div class="cart-line__meta" data-mods></div>
          <div class="cart-line__meta cart-line__discount" data-discount></div>
        </div>
        <div class="cart-line__total" data-total></div>
        <div class="cart-line__controls">
          <div class="pos-qty" role="group" data-qty-group>
            <button type="button" data-step="-1" data-dec></button>
            <input type="text" inputmode="numeric" autocomplete="off" maxlength="4" data-qty />
            <button type="button" data-step="1" data-inc></button>
          </div>
          <button type="button" class="btn btn--neutral btn--sm" data-discount-btn>Discount</button>
          <button type="button" class="btn btn--danger-ghost btn--sm" data-remove>Remove</button>
        </div>`,
    );
    const input = /** @type {HTMLInputElement} */ (this.querySelector('[data-qty]'));
    input.addEventListener('focus', () => input.select());
    input.addEventListener('change', () => this.#emitQty(input.value));
    input.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        this.#emitQty(input.value);
      }
    });
    this.addEventListener('click', (event) => {
      const button = /** @type {HTMLElement | null} */ (/** @type {HTMLElement} */ (event.target).closest('button'));
      const line = this.#line;
      if (!button || !line) return;
      if (button.dataset.step)
        emit(this, 'pos-line-qty', { key: line.key, qty: line.qty + Number(button.dataset.step) });
      else if (button.hasAttribute('data-remove')) emit(this, 'pos-line-remove', { key: line.key });
      else if (button.hasAttribute('data-discount-btn')) emit(this, 'pos-line-discount', { key: line.key });
    });
    this.#built = true;
  }

  /** @param {string} text */
  #emitQty(text) {
    const line = this.#line;
    if (!line) return;
    const qty = /^\d+$/.test(text.trim()) ? Number(text.trim()) : NaN;
    if (qty === line.qty) return;
    emit(this, 'pos-line-qty', { key: line.key, qty });
  }

  #update() {
    const line = this.#line;
    if (!line || !this.isConnected) return;
    if (!this.#built) this.#build();
    const priced = this.#priced;
    const set = (/** @type {string} */ sel, /** @type {string} */ text) => {
      const el = /** @type {HTMLElement} */ (this.querySelector(sel));
      el.textContent = text;
      el.hidden = text === '';
    };
    const unit =
      priced?.unit_price_centavos ?? line.priceCentavos + line.modifiers.reduce((s, m) => s + m.deltaCentavos, 0);
    set('[data-name]', line.name);
    set('[data-unit]', `${line.qty} × ${formatCentavos(unit)}`);
    set(
      '[data-mods]',
      line.modifiers
        .map((m) => (m.deltaCentavos ? `${m.name} +${formatCentavos(m.deltaCentavos)}` : m.name))
        .join(', '),
    );
    const off = priced?.discount_centavos ?? 0;
    const label = line.kind === 'bundle' && off > 0 ? 'Bundle discount' : (line.discount?.code ?? '');
    set('[data-discount]', label ? `${label} −${formatCentavos(off)}` : '');
    set('[data-total]', priced ? formatCentavos(priced.line_net_centavos) : '—');
    const input = /** @type {HTMLInputElement} */ (this.querySelector('[data-qty]'));
    if (document.activeElement !== input || input.value === '') input.value = String(line.qty);
    input.setAttribute('aria-label', `Quantity of ${line.name}`);
    /** @type {HTMLElement} */ (this.querySelector('[data-qty-group]')).setAttribute(
      'aria-label',
      `Quantity of ${line.name}`,
    );
    const dec = /** @type {HTMLButtonElement} */ (this.querySelector('[data-dec]'));
    dec.textContent = '−';
    dec.setAttribute('aria-label', `One fewer ${line.name}`);
    dec.disabled = line.qty <= 1;
    const inc = /** @type {HTMLButtonElement} */ (this.querySelector('[data-inc]'));
    inc.textContent = '+';
    inc.setAttribute('aria-label', `One more ${line.name}`);
    const discountButton = /** @type {HTMLButtonElement} */ (this.querySelector('[data-discount-btn]'));
    discountButton.setAttribute('aria-label', `Discount for ${line.name}`);
    discountButton.hidden = line.kind === 'bundle' || !line.discountEligible;
    /** @type {HTMLElement} */ (this.querySelector('[data-remove]')).setAttribute('aria-label', `Remove ${line.name}`);
  }
}

if (!customElements.get('pos-cart-line')) customElements.define('pos-cart-line', PosCartLine);
