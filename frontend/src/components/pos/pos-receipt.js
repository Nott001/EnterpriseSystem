// @ts-check
/**
 * <pos-receipt width="58|80">: a receipt as `GET /pos/sales/{id}/receipt` returns it (spec 09 §8, §4).
 *
 * Shows the company name and TIN, the profile header, terminal, cashier, receipt number, date and time; the
 * lines (name, attributes marked "show on receipt", qty × price, modifiers, discount label and amount, the
 * masked discount reference); totals with the VAT breakdown; payments and change; the footer and the legal
 * line. A reprint is marked REPRINT and a voided sale VOIDED.
 *
 * `printReceipt(receipt, width)` prints only the receipt on 58 mm or 80 mm roll paper (print.css).
 */
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';

/** @typedef {58 | 80} ReceiptWidth */

const STORAGE_KEY = 'pos.receiptWidth';

/** The receipt width kept for this device (localStorage), 58 mm by default. @returns {ReceiptWidth} */
export function savedReceiptWidth() {
  try {
    return localStorage.getItem(STORAGE_KEY) === '80' ? 80 : 58;
  } catch {
    return 58;
  }
}

/** @param {ReceiptWidth} width */
export function saveReceiptWidth(width) {
  try {
    localStorage.setItem(STORAGE_KEY, String(width));
  } catch {
    // Private mode: the width resets next time.
  }
}

/** @param {string} iso */
function dateTime(iso) {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' }).format(
    d,
  );
}

/** @param {number} c */
const amount = (c) => formatCentavos(c).replace('₱', '');

/** @param {string} label @param {string} value @param {boolean} [strong] */
function row(label, value, strong = false) {
  return strong
    ? html`<div class="receipt__row"><b>${label}</b><b>${value}</b></div>`
    : html`<div class="receipt__row"><span>${label}</span><span>${value}</span></div>`;
}

/** @type {Record<string, string>} */
const METHODS = { CASH: 'Cash', CARD_EXTERNAL: 'Card', EWALLET_EXTERNAL: 'E-wallet' };

/**
 * The receipt content.
 * @param {any} r
 * @param {ReceiptWidth} width
 */
export function receiptContent(r, width = 58) {
  const company = r.company ?? {};
  const totals = r.totals ?? {};
  const vat = r.tax_mode === 'vat_inclusive';
  return html`<article class="receipt receipt--${String(width)}" aria-label="${`Receipt ${r.receipt_no}`}">
    <div class="receipt__center">
      ${r.reprint ? html`<div class="receipt__mark">REPRINT</div>` : null}
      ${r.status === 'voided' ? html`<div class="receipt__mark">VOIDED</div>` : null}
      <b>${company.trade_name || company.legal_name || ''}</b>
      ${company.trade_name && company.legal_name ? html`<br />${company.legal_name}` : null}
      ${company.address ? html`<br />${company.address}` : null} ${company.tin ? html`<br />TIN ${company.tin}` : null}
      ${r.header ? html`<br />${r.header}` : null}
    </div>
    <hr />
    ${row('Receipt', r.receipt_no)} ${row('Date', dateTime(r.completed_at))} ${row('Terminal', r.terminal_code)}
    ${row('Cashier', r.cashier_name ?? '')}
    <hr />
    <ul class="receipt__lines">
      ${(r.lines ?? []).map(
        (/** @type {any} */ l) =>
          html`<li>
            <div>${l.name}</div>
            ${(l.attributes ?? []).map((/** @type {any} */ a) => html`<div>&nbsp;${a.label}: ${a.value}</div>`)}
            ${(l.modifiers ?? []).map(
              (/** @type {any} */ m) =>
                html`<div>&nbsp;+ ${m.name}${m.price_delta_centavos ? ` ${amount(m.price_delta_centavos)}` : ''}</div>`,
            )}
            ${row(`  ${l.qty} × ${amount(l.unit_price_centavos)}`, amount(l.line_gross_centavos))}
            ${
              l.discount_centavos > 0
                ? row(
                    `  ${l.discount_code ?? 'Discount'}${l.reference_masked ? ` ${l.reference_masked}` : ''}`,
                    `-${amount(l.discount_centavos)}`,
                  )
                : null
            }
            ${l.refunded_qty > 0 ? html`<div>&nbsp;Refunded: ${String(l.refunded_qty)}</div>` : null}
          </li>`,
      )}
    </ul>
    <hr />
    ${row('Subtotal', amount(totals.gross_total_centavos ?? 0))}
    ${(totals.discount_total_centavos ?? 0) > 0 ? row('Discounts', `-${amount(totals.discount_total_centavos)}`) : null}
    ${row('TOTAL', amount(totals.amount_due_centavos ?? 0), true)}
    ${
      vat
        ? html`${row('VATable sales', amount(totals.vatable_sales_centavos ?? 0))}
          ${row(`VAT ${(r.vat_ppm ?? 0) / 10000}%`, amount(totals.vat_amount_centavos ?? 0))}
          ${row('VAT-exempt sales', amount(totals.vat_exempt_sales_centavos ?? 0))}`
        : null
    }
    <hr />
    ${(r.payments ?? []).map((/** @type {any} */ p) =>
      row(
        `${METHODS[p.method] ?? p.method}${p.card_brand ? ` ${p.card_brand}` : ''}${p.card_last4 ? ` ••••${p.card_last4}` : ''}${p.provider ? ` ${p.provider}` : ''}`,
        amount(p.amount_centavos),
      ),
    )}
    ${row('Change', amount(totals.change_centavos ?? 0))}
    ${
      r.signature_lines
        ? html`<hr />
            <div>Name: ____________________</div>
            <div>ID no.: __________________</div>
            <div>Signature: _______________</div>`
        : null
    }
    <hr />
    ${r.footer ? html`<div class="receipt__center">${r.footer}</div>` : null}
    <div class="receipt__center">
      ${
        r.legal?.official
          ? html`PTU ${r.legal.ptu_number} · Accr. ${r.legal.accreditation_number}<br />MIN ${r.legal.min} · S/N
              ${r.legal.serial_number}`
          : (r.legal?.text ?? 'This is not an official receipt.')
      }
    </div>
  </article>`;
}

export class PosReceipt extends HTMLElement {
  /** @type {any} */
  #receipt = null;

  static observedAttributes = ['width'];

  /** @param {any} receipt */
  set receipt(receipt) {
    this.#receipt = receipt;
    this.#render();
  }

  get receipt() {
    return this.#receipt;
  }

  connectedCallback() {
    this.#render();
  }

  attributeChangedCallback() {
    this.#render();
  }

  #render() {
    if (!this.isConnected || !this.#receipt) return;
    this.replaceChildren(receiptContent(this.#receipt, this.getAttribute('width') === '80' ? 80 : 58));
  }
}

if (!customElements.get('pos-receipt')) customElements.define('pos-receipt', PosReceipt);

/**
 * Prints only this receipt: a print root holds a copy, `data-printing="receipt"` hides everything else
 * (print.css), and the root goes away after printing.
 * @param {any} receipt
 * @param {ReceiptWidth} width
 */
export function printReceipt(receipt, width) {
  const root = document.createElement('div');
  root.className = 'pos-print-root';
  root.append(receiptContent(receipt, width));
  document.body.append(root);
  const html_ = document.documentElement;
  html_.dataset.printing = 'receipt';
  const done = () => {
    delete html_.dataset.printing;
    root.remove();
    window.removeEventListener('afterprint', done);
  };
  window.addEventListener('afterprint', done);
  try {
    window.print();
  } finally {
    // Browsers without afterprint (and test environments) clean up right away.
    if (!('onafterprint' in window)) done();
  }
}
