// @ts-check
/**
 * <pos-cart>: the current sale (design system §11): heading with the item count, the lines (<pos-cart-line>),
 * the first broken rule (if any) and the totals: subtotal, discounts, VAT breakdown and the total due.
 *
 * Set `view` = `{ cart, totals, error }` (cart-store Cart, calculator SaleTotals or null, SaleRuleError or null).
 * Nothing is added up here: every figure comes from `totals` (spec 09 §8).
 * Lines are kept per `key`, so the control in use keeps focus. Clear emits a bubbling `pos-cart-clear`.
 */
import { emit } from '../../core/events.js';
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';
import './pos-cart-line.js';

/** @typedef {import('../../modules/sales/cart-store.js').Cart} Cart */
/** @typedef {import('../../modules/sales/calc/sale-calculator.js').SaleTotals} SaleTotals */
/** @typedef {import('./pos-cart-line.js').PosCartLine} PosCartLine */
/** @typedef {{ cart: Cart, totals: SaleTotals | null, error: { message: string } | null }} CartView */

let cartCount = 0;

export class PosCart extends HTMLElement {
  /** @type {CartView | null} */
  #view = null;
  #built = false;
  #headingId = `pos-cart-heading-${(cartCount += 1)}`;

  /** @param {CartView} view */
  set view(view) {
    this.#view = view;
    this.#update();
  }

  connectedCallback() {
    this.#update();
  }

  #build() {
    this.replaceChildren(
      html`<div class="cart__head">
          <h2 class="cart__title" id="${this.#headingId}">
            Current sale <span class="tag tag--gray" data-count></span>
          </h2>
          <button type="button" class="btn btn--danger-ghost btn--sm" data-clear>Clear sale</button>
        </div>
        <div role="list" class="cart__lines" aria-labelledby="${this.#headingId}" data-lines></div>
        <p class="cart__empty" data-empty>Tap a product or search to start a sale.</p>
        <p class="alert alert--danger" role="alert" data-error hidden></p>
        <dl class="totals" aria-label="Totals" data-totals></dl>`,
    );
    this.querySelector('[data-clear]')?.addEventListener('click', () => emit(this, 'pos-cart-clear', {}));
    this.#built = true;
  }

  #update() {
    const view = this.#view;
    if (!view || !this.isConnected) return;
    if (!this.#built) this.#build();
    const { cart, totals, error } = view;
    const lines = /** @type {HTMLElement} */ (this.querySelector('[data-lines]'));
    /** @type {Map<string, PosCartLine>} */
    const existing = new Map();
    for (const el of /** @type {NodeListOf<PosCartLine>} */ (lines.querySelectorAll('pos-cart-line'))) {
      existing.set(el.dataset.key ?? '', el);
    }
    const wanted = cart.lines.map((line, i) => {
      const el = existing.get(line.key) ?? /** @type {PosCartLine} */ (document.createElement('pos-cart-line'));
      el.dataset.key = line.key;
      existing.delete(line.key);
      return { el, line, priced: totals?.lines[i] ?? null };
    });
    for (const el of existing.values()) el.remove();
    wanted.forEach(({ el }, i) => {
      if (lines.children[i] !== el) lines.insertBefore(el, lines.children[i] ?? null);
    });
    for (const { el, line, priced } of wanted) {
      el.line = line;
      el.priced = priced;
    }

    const count = totals?.total_qty ?? cart.lines.reduce((s, l) => s + l.qty, 0);
    /** @type {HTMLElement} */ (this.querySelector('[data-count]')).textContent =
      `${count} ${count === 1 ? 'item' : 'items'}`;
    /** @type {HTMLElement} */ (this.querySelector('[data-empty]')).hidden = cart.lines.length > 0;
    /** @type {HTMLButtonElement} */ (this.querySelector('[data-clear]')).disabled = cart.lines.length === 0;
    const alert = /** @type {HTMLElement} */ (this.querySelector('[data-error]'));
    alert.textContent = error?.message ?? '';
    alert.hidden = !error;

    const dl = /** @type {HTMLElement} */ (this.querySelector('[data-totals]'));
    if (!totals) {
      dl.replaceChildren(row('Total', '—', 'grand'));
      return;
    }
    dl.replaceChildren(
      html`${row('Subtotal', formatCentavos(totals.gross_total_centavos))}
      ${
        totals.discount_total_centavos > 0
          ? row('Discounts', `−${formatCentavos(totals.discount_total_centavos)}`, 'discount')
          : null
      }
      ${
        cart.taxMode === 'vat_inclusive'
          ? html`${row('VATable sales', formatCentavos(totals.vatable_sales_centavos), 'minor')}
            ${row('VAT', formatCentavos(totals.vat_amount_centavos), 'minor')}
            ${
              totals.vat_exempt_sales_centavos > 0
                ? row('VAT-exempt sales', formatCentavos(totals.vat_exempt_sales_centavos), 'minor')
                : null
            }`
          : null
      }
      ${row('Total', formatCentavos(totals.amount_due_centavos), 'grand')}`,
    );
  }
}

/**
 * @param {string} label
 * @param {string} value
 * @param {string} [variant]
 */
function row(label, value, variant) {
  return html`<div class="totals__row${variant ? ` totals__row--${variant}` : ''}">
    <dt>${label}</dt>
    <dd data-total-of="${label}">${value}</dd>
  </div>`;
}

if (!customElements.get('pos-cart')) customElements.define('pos-cart', PosCart);
