// @ts-check
/**
 * Register dialogs around a shift (spec 09 §2): cash in/out, the X- or Z-reading, and the receipt after a sale
 * (with Print, the 58/80 mm choice kept on this device).
 */
import { html } from '../../core/html.js';
import { newIdempotencyKey } from '../../core/idempotency.js';
import { formatCentavos, parseMoney } from '../../core/money.js';
import { field, posDialog } from '../../components/pos/pos-dialog.js';
import { printReceipt, saveReceiptWidth, savedReceiptWidth } from '../../components/pos/pos-receipt.js';
import '../../components/pos/pos-receipt.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

const MAX_MOVEMENT = 1_000_000;

/**
 * Paid-in / paid-out (`POST /pos/shifts/{id}/cash-movements`). Resolves the updated shift or null.
 * @param {ApiClient} api
 * @param {any} shift
 */
export function cashMovementDialog(api, shift) {
  /** @type {{ body: string, key: string } | null} */
  let pendingRequest = null;
  const fields = html`<fieldset class="stack stack--sm">
      <legend>Type</legend>
      <label class="pos-option"><input type="radio" name="type" value="paid_out" checked /> Cash out (paid-out)</label>
      <label class="pos-option"><input type="radio" name="type" value="paid_in" /> Cash in (paid-in)</label>
    </fieldset>
    <app-form-field label="Amount (₱)" hint="Up to 10,000.00." required>
      <input class="input" name="amount_centavos" inputmode="decimal" autocomplete="off" />
    </app-form-field>
    <app-form-field label="Reason" required>
      <input class="input" name="reason" maxlength="200" autocomplete="off" />
    </app-form-field>`;
  return posDialog({
    heading: 'Cash in or out',
    size: 'sm',
    fields,
    submitLabel: 'Record',
    async submit(form, ui) {
      let amount = NaN;
      try {
        amount = parseMoney(field(form, 'amount_centavos'));
      } catch {
        // stays NaN
      }
      if (!Number.isInteger(amount) || amount < 1 || amount > MAX_MOVEMENT) {
        ui.fieldError('amount_centavos', 'Enter an amount from 0.01 to 10,000.00.');
        return undefined;
      }
      const reason = field(form, 'reason');
      if (reason.length < 3) {
        ui.fieldError('reason', 'Give a reason of at least 3 characters.');
        return undefined;
      }
      const type = /** @type {HTMLInputElement} */ (form.querySelector('input[name="type"]:checked')).value;
      const body = {
        type,
        amount_centavos: amount,
        reason,
      };
      const serialized = JSON.stringify(body);
      if (pendingRequest?.body !== serialized) pendingRequest = { body: serialized, key: newIdempotencyKey() };
      const { data } = await api.post(`/pos/shifts/${encodeURIComponent(shift.id)}/cash-movements`, body, {
        idempotencyKey: pendingRequest.key,
      });
      pendingRequest = null;
      return data;
    },
  });
}

/** @type {Record<string, string>} */
const METHOD_NAMES = { CASH: 'Cash', CARD_EXTERNAL: 'Card', EWALLET_EXTERNAL: 'E-wallet' };

/**
 * @param {string} label
 * @param {string} value
 */
const row = (label, value) =>
  html`<div class="totals__row">
    <dt>${label}</dt>
    <dd>${value}</dd>
  </div>`;

/**
 * The content of an X- or Z-reading.
 * @param {any} reading `{ type, generated_at, cashier_name, data }`
 */
export function readingContent(reading) {
  const d = reading.data ?? {};
  const cash = d.cash ?? {};
  return html`<dl class="totals">
      ${row('Terminal', d.terminal_code ?? '')} ${row('Cashier', reading.cashier_name ?? '')}
      ${row('Receipts', `${d.receipts?.count ?? 0}${d.receipts?.first ? ` (${d.receipts.first} to ${d.receipts.last})` : ''}`)}
      ${row('Gross sales', formatCentavos(d.sales?.gross_centavos ?? 0))}
      ${row('Discounts', formatCentavos(d.sales?.discount_centavos ?? 0))}
      ${row('Net sales', formatCentavos(d.sales?.net_centavos ?? 0))}
      ${row('VATable sales', formatCentavos(d.vat?.vatable_sales_centavos ?? 0))}
      ${row('VAT', formatCentavos(d.vat?.vat_amount_centavos ?? 0))}
      ${row('VAT-exempt sales', formatCentavos(d.vat?.vat_exempt_sales_centavos ?? 0))}
      ${(d.discounts ?? []).map((/** @type {any} */ x) => row(`Discount ${x.code} (${x.count})`, formatCentavos(x.amount_centavos)))}
      ${(d.payments ?? []).map((/** @type {any} */ p) =>
        row(`${METHOD_NAMES[p.method] ?? p.method} (${p.count})`, formatCentavos(p.amount_centavos)),
      )}
      ${row(`Voids (${d.voids?.count ?? 0})`, formatCentavos(d.voids?.amount_centavos ?? 0))}
      ${row(`Refunds (${d.refunds?.count ?? 0})`, formatCentavos(d.refunds?.amount_centavos ?? 0))}
    </dl>
    <dl class="totals">
      ${row('Opening float', formatCentavos(cash.opening_float_centavos ?? 0))}
      ${row('Cash sales', formatCentavos(cash.sale_in ?? 0))}
      ${row('Change given', formatCentavos(cash.change_out ?? 0))}
      ${row('Cash refunds', formatCentavos(cash.refund_out ?? 0))}
      ${row('Voided cash', formatCentavos(cash.void_out ?? 0))} ${row('Paid in', formatCentavos(cash.paid_in ?? 0))}
      ${row('Paid out', formatCentavos(cash.paid_out ?? 0))}
      <div class="totals__row totals__row--grand">
        <dt>Expected cash</dt>
        <dd>${formatCentavos(cash.expected_centavos ?? 0)}</dd>
      </div>
    </dl>`;
}

/**
 * Shows a reading; for a Z-reading also the close result (counted cash and variance).
 * @param {any} reading
 * @param {any} [closed] The closed shift, for a Z-reading.
 */
export function showReading(reading, closed) {
  const title = reading.type === 'Z' ? 'Shift closed · Z-reading' : 'X-reading';
  return posDialog({
    heading: title,
    size: 'md',
    submitLabel: 'Done',
    cancelLabel: null,
    fields: html`<div class="stack" role="region" aria-label="Reading details" tabindex="0">
      ${
        closed
          ? html`<dl class="totals">
              ${row('Counted cash', formatCentavos(closed.counted_cash_centavos ?? 0))}
              <div class="totals__row totals__row--grand">
                <dt>Variance</dt>
                <dd>${formatCentavos(closed.variance_centavos ?? 0)}</dd>
              </div>
            </dl>`
          : null
      }
      ${readingContent(reading)}
    </div>`,
    submit: () => true,
  });
}

/**
 * The receipt after a sale or a lookup, with Print (58 or 80 mm, remembered on this device).
 * @param {any} receipt
 * @param {{ heading?: string, autoPrint?: boolean }} [options]
 */
export function receiptDialog(receipt, { heading = 'Sale complete', autoPrint = false } = {}) {
  let width = savedReceiptWidth();
  const fields = html`${
      heading === 'Sale complete'
        ? html`<p class="alert alert--success">
            Change due: <strong>${formatCentavos(receipt.totals?.change_centavos ?? 0)}</strong>
          </p>`
        : null
    }
    <fieldset class="seg" role="group">
      <legend class="visually-hidden">Paper width</legend>
      <label class="pos-option"><input type="radio" name="width" value="58" /> 58 mm</label>
      <label class="pos-option"><input type="radio" name="width" value="80" /> 80 mm</label>
    </fieldset>
    <div class="pos-receipt-preview"><pos-receipt></pos-receipt></div>`;
  return posDialog({
    heading,
    size: 'md',
    fields,
    submitLabel: 'Print receipt',
    cancelLabel: 'Close',
    onOpen(form) {
      const view = /** @type {import('../../components/pos/pos-receipt.js').PosReceipt} */ (
        form.querySelector('pos-receipt')
      );
      view.setAttribute('width', String(width));
      view.receipt = receipt;
      for (const radio of /** @type {NodeListOf<HTMLInputElement>} */ (form.querySelectorAll('input[name="width"]'))) {
        radio.checked = radio.value === String(width);
        radio.addEventListener('change', () => {
          width = radio.value === '80' ? 80 : 58;
          saveReceiptWidth(width);
          view.setAttribute('width', String(width));
        });
      }
      if (autoPrint) printReceipt(receipt, width);
    },
    submit() {
      printReceipt(receipt, width);
      return undefined; // Stays open: the cashier may print again, then closes it.
    },
  });
}
