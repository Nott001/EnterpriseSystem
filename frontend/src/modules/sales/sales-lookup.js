// @ts-check
/**
 * Sales lookup on the register (spec 09 §2 steps 10–11, ADR 030 item 8): this shift's sales, newest first, or a
 * search by receipt number; then Reprint, Void (same shift, supervisor approval) or Refund (by line and
 * quantity, within the refund window, cash or the original method, supervisor approval).
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { newIdempotencyKey } from '../../core/idempotency.js';
import { formatCentavos } from '../../core/money.js';
import { field, posDialog } from '../../components/pos/pos-dialog.js';
import { requestSupervisor } from '../../components/pos/pos-supervisor-auth.js';
import { refundAmount } from './calc/sale-calculator.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */
/** @typedef {{ type: 'reprint' | 'void' | 'refund', saleId: string }} LookupChoice */

/** @type {Record<string, string>} */
const STATUS = { completed: 'Completed', voided: 'Voided', partially_refunded: 'Part refunded', refunded: 'Refunded' };
/** @type {Record<string, string>} */
const METHODS = { CASH: 'Cash', CARD_EXTERNAL: 'Card', EWALLET_EXTERNAL: 'E-wallet' };

/** @param {string} iso */
const time = (iso) =>
  new Intl.DateTimeFormat('en-PH', { timeStyle: 'short', timeZone: 'Asia/Manila' }).format(new Date(iso));

/**
 * @param {ApiClient} api
 * @param {{ shiftId: string }} options
 * @returns {Promise<LookupChoice | null>}
 */
export async function lookupSale(api, { shiftId }) {
  /** @type {LookupChoice | null} */
  let chosen = null;
  const fields = html`<app-form-field
      label="Receipt number"
      hint="For example 00000012, or leave empty for this shift's sales."
    >
      <input class="input" name="q" maxlength="40" autocomplete="off" spellcheck="false" />
    </app-form-field>
    <p class="visually-hidden" role="status" data-status></p>
    <ul class="pos-sales" aria-label="Sales" data-results></ul>`;

  /** @param {HTMLFormElement} form */
  const load = async (form) => {
    const q = field(form, 'q');
    const status = /** @type {HTMLElement} */ (form.querySelector('[data-status]'));
    const list = /** @type {HTMLElement} */ (form.querySelector('[data-results]'));
    const { data } = await api.get('/pos/sales', {
      query:
        q.length >= 2
          ? { q, sort: '-completed_at', page: { size: 20 } }
          : { filter: { shift: shiftId }, sort: '-completed_at', page: { size: 20 } },
    });
    const sales = Array.isArray(data) ? data : [];
    status.textContent = sales.length === 0 ? 'No sales found.' : `${sales.length} sales found.`;
    list.replaceChildren(
      html`${
        sales.length === 0
          ? html`<li class="text-muted">No sales found.</li>`
          : sales.map(
              (/** @type {any} */ s) =>
                html`<li>
                  <span
                    ><strong>${s.receipt_no}</strong> · ${time(s.completed_at)} · ${STATUS[s.status] ?? s.status}</span
                  >
                  <span>${formatCentavos(s.amount_due_centavos)}</span>
                  <span class="btn-row">
                    <button
                      type="button"
                      class="btn btn--neutral btn--sm"
                      data-choose="reprint"
                      data-sale="${s.id}"
                      aria-label="${`Reprint ${s.receipt_no}`}"
                    >
                      Reprint
                    </button>
                    ${
                      s.status === 'completed'
                        ? html`<button
                            type="button"
                            class="btn btn--neutral btn--sm"
                            data-choose="void"
                            data-sale="${s.id}"
                            aria-label="${`Void ${s.receipt_no}`}"
                          >
                            Void
                          </button>`
                        : null
                    }
                    ${
                      s.status === 'completed' || s.status === 'partially_refunded'
                        ? html`<button
                            type="button"
                            class="btn btn--neutral btn--sm"
                            data-choose="refund"
                            data-sale="${s.id}"
                            aria-label="${`Refund ${s.receipt_no}`}"
                          >
                            Refund
                          </button>`
                        : null
                    }
                  </span>
                </li>`,
            )
      }`,
    );
  };

  await posDialog({
    heading: 'Sales',
    size: 'lg',
    fields,
    submitLabel: 'Search',
    cancelLabel: 'Close',
    onOpen(form, ui) {
      form.addEventListener('click', (event) => {
        const button = /** @type {HTMLElement | null} */ (
          /** @type {HTMLElement} */ (event.target).closest('[data-choose]')
        );
        if (!button) return;
        chosen = {
          type: /** @type {LookupChoice['type']} */ (button.dataset.choose),
          saleId: String(button.dataset.sale),
        };
        ui.modal.close('confirm');
      });
      load(form).catch((error) =>
        ui.alert(error instanceof ApiError ? error.detail || error.title : 'The sales could not load.'),
      );
    },
    async submit(form) {
      await load(form);
      return undefined;
    },
  });
  return chosen;
}

/**
 * Void with a reason and a supervisor approval. Resolves the updated sale (receipt shape) or null.
 * @param {ApiClient} api
 * @param {string} saleId
 */
export function voidSale(api, saleId) {
  let authorization = /** @type {string | null} */ (null);
  const key = newIdempotencyKey();
  return posDialog({
    heading: 'Void sale',
    size: 'sm',
    danger: true,
    submitLabel: 'Void sale',
    fields: html`<p>
        Voiding cancels the whole sale and returns its cash from the drawer. Only sales of this shift can be voided.
      </p>
      <app-form-field label="Reason" required>
        <input class="input" name="reason" maxlength="255" autocomplete="off" />
      </app-form-field>`,
    async submit(form, ui) {
      const reason = field(form, 'reason');
      if (reason.length < 3) {
        ui.fieldError('reason', 'Give a reason of at least 3 characters.');
        return undefined;
      }
      authorization ??= await requestSupervisor(api, { action: 'void', saleId });
      if (!authorization) return undefined;
      try {
        const { data } = await api.post(
          `/pos/sales/${encodeURIComponent(saleId)}/void`,
          { reason, authorization_id: authorization },
          { idempotencyKey: key },
        );
        return data;
      } catch (error) {
        if (error instanceof ApiError && error.status === 403) authorization = null; // Used or expired: ask again.
        throw error;
      }
    },
  });
}

/**
 * Refund by line and quantity. Loads the sale, shows what can still be refunded and the amount (§3.6), then asks
 * for a supervisor approval. Resolves the refund or null.
 * @param {ApiClient} api
 * @param {string} saleId
 */
export async function refundSale(api, saleId) {
  const { data: sale } = await api.get(`/pos/sales/${encodeURIComponent(saleId)}`);
  const methods = [...new Set(['CASH', ...(sale.payments ?? []).map((/** @type {any} */ p) => p.method)])];
  const lines = (sale.lines ?? []).filter((/** @type {any} */ l) => l.refunded_qty < l.qty);
  let authorization = /** @type {string | null} */ (null);
  const key = newIdempotencyKey();

  const fields = html`<p>Receipt <strong>${sale.receipt_no}</strong>. Enter how many of each item to refund.</p>
    <div class="table-wrap">
      <table class="pos-count">
        <caption class="visually-hidden">
          Items to refund
        </caption>
        <thead>
          <tr>
            <th scope="col">Item</th>
            <th scope="col">Refund qty</th>
            <th scope="col">Can refund</th>
          </tr>
        </thead>
        <tbody>
          ${lines.map(
            (/** @type {any} */ l) =>
              html`<tr>
                <th scope="row">${l.name}</th>
                <td>
                  <input
                    class="input"
                    name="${`line-${l.line_no}`}"
                    inputmode="numeric"
                    maxlength="4"
                    autocomplete="off"
                    aria-label="${`Refund quantity of ${l.name}`}"
                  />
                </td>
                <td>${String(l.qty - l.refunded_qty)}</td>
              </tr>`,
          )}
        </tbody>
      </table>
    </div>
    <p data-refund-total aria-live="polite">Estimated refund: ₱0.00</p>
    <fieldset class="stack stack--sm">
      <legend>Refund method</legend>
      ${methods.map(
        (m) =>
          html`<label class="pos-option"><input type="radio" name="method" value="${m}" /> ${METHODS[m] ?? m}</label>`,
      )}
    </fieldset>
    <app-form-field label="Refund reference" hint="The approval code of the card or e-wallet refund." data-ref hidden>
      <input class="input" name="reference_no" maxlength="40" autocomplete="off" spellcheck="false" />
    </app-form-field>
    <app-form-field label="Reason" required>
      <input class="input" name="reason" maxlength="255" autocomplete="off" />
    </app-form-field>`;

  /** @param {HTMLFormElement} form */
  const read = (form) => {
    /** @type {{ line_no: number, qty: number }[]} */
    const chosen = [];
    let total = 0;
    let bad = /** @type {string | null} */ (null);
    for (const l of lines) {
      const text = field(form, `line-${l.line_no}`);
      if (text === '') continue;
      const qty = /^\d+$/.test(text) ? Number(text) : NaN;
      if (!Number.isInteger(qty) || qty < 0 || qty > l.qty - l.refunded_qty) {
        bad ??= `line-${l.line_no}`;
        continue;
      }
      if (qty === 0) continue;
      chosen.push({ line_no: l.line_no, qty });
      // The amount shown is an estimate for the remaining units; the server computes the exact refund.
      total += refundAmount({
        line_net_centavos: l.line_net_centavos,
        qty: l.qty,
        refunded_qty: l.refunded_qty,
        refunded_amount_centavos: Math.round((l.line_net_centavos * l.refunded_qty) / l.qty),
        refund_qty: qty,
      });
    }
    return { chosen, total, bad };
  };

  return posDialog({
    heading: 'Refund',
    size: 'md',
    submitLabel: 'Refund',
    danger: true,
    fields,
    onOpen(form) {
      const radios = /** @type {HTMLInputElement[]} */ ([...form.querySelectorAll('input[name="method"]')]);
      radios[0].checked = true;
      const ref = /** @type {HTMLElement} */ (form.querySelector('[data-ref]'));
      const sync = () => {
        ref.hidden = radios.find((x) => x.checked)?.value === 'CASH';
      };
      for (const r of radios) r.addEventListener('change', sync);
      sync();
      form.addEventListener('input', () => {
        /** @type {HTMLElement} */ (form.querySelector('[data-refund-total]')).textContent =
          `Estimated refund: ${formatCentavos(read(form).total)}`;
      });
    },
    async submit(form, ui) {
      const { chosen, bad } = read(form);
      if (bad) {
        ui.alert('A refund quantity is more than can still be refunded.');
        /** @type {HTMLElement | null} */ (form.querySelector(`[name="${bad}"]`))?.focus();
        return undefined;
      }
      if (chosen.length === 0) {
        ui.alert('Enter a quantity for at least one item.');
        return undefined;
      }
      const method = /** @type {HTMLInputElement} */ (form.querySelector('input[name="method"]:checked')).value;
      const reference = field(form, 'reference_no');
      if (method !== 'CASH' && !/^[A-Za-z0-9-]{1,40}$/.test(reference)) {
        ui.fieldError('reference_no', 'Enter the refund approval code (letters, digits or dashes).');
        return undefined;
      }
      const reason = field(form, 'reason');
      if (reason.length < 3) {
        ui.fieldError('reason', 'Give a reason of at least 3 characters.');
        return undefined;
      }
      authorization ??= await requestSupervisor(api, { action: 'refund', saleId });
      if (!authorization) return undefined;
      try {
        const { data } = await api.post(
          `/pos/sales/${encodeURIComponent(saleId)}/refunds`,
          {
            lines: chosen,
            method,
            reference_no: method === 'CASH' ? null : reference,
            reason,
            authorization_id: authorization,
          },
          { idempotencyKey: key },
        );
        return data;
      } catch (error) {
        if (error instanceof ApiError && error.status === 403) authorization = null;
        throw error;
      }
    },
  });
}
