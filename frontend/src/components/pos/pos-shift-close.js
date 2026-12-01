// @ts-check
/**
 * `closeShiftDialog(api, { shift, byOther })`: close a shift with a denomination count (spec 09 §2 step 12).
 *
 * One count field per note and coin; the counted total, the expected cash and the variance update as the
 * cashier types (the server recomputes all three). A note is asked for when a supervisor closes another
 * cashier's shift, and when the variance is over the limit, which also needs a supervisor approval
 * (`VARIANCE_NEEDS_AUTHORIZATION`): the approval dialog opens and the close is retried with it.
 * The request needs a recent sign-in (re-auth) and carries an Idempotency-Key.
 * Resolves `{ shift, reading }` from the server, or null when cancelled.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { newIdempotencyKey } from '../../core/idempotency.js';
import { formatCentavos } from '../../core/money.js';
import { countTotal, DENOMINATIONS } from '../../modules/sales/register-model.js';
import { field, posDialog } from './pos-dialog.js';
import { requestSupervisor } from './pos-supervisor-auth.js';

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */

const MAX_COUNT = 100_000;

/** @param {number} d */
const denominationLabel = (d) => (d >= 100 ? `₱${(d / 100).toLocaleString('en-PH')}` : `${d}¢`);

/**
 * @param {ApiClient} api
 * @param {{ shift: any, byOther: boolean }} options
 * @returns {Promise<{ shift: any, reading: any } | null>}
 */
export function closeShiftDialog(api, { shift, byOther }) {
  const expected = Number(shift.cash?.expected_centavos ?? 0);
  const fields = html`<p>
      ${byOther ? `Closing the shift of ${shift.cashier?.display_name ?? 'another cashier'}. ` : ''}Count the drawer and
      enter how many of each note and coin.
    </p>
    <div class="table-scroll">
      <table class="pos-count">
        <caption class="visually-hidden">
          Cash count
        </caption>
        <thead>
          <tr>
            <th scope="col">Note or coin</th>
            <th scope="col">Count</th>
            <th scope="col">Amount</th>
          </tr>
        </thead>
        <tbody>
          ${DENOMINATIONS.map(
            (d) =>
              html`<tr>
                <th scope="row">${denominationLabel(d)}</th>
                <td>
                  <input
                    class="input"
                    name="${`d-${d}`}"
                    inputmode="numeric"
                    autocomplete="off"
                    maxlength="6"
                    aria-label="${`Count of ${denominationLabel(d)}`}"
                  />
                </td>
                <td data-line="${String(d)}">₱0.00</td>
              </tr>`,
          )}
        </tbody>
      </table>
    </div>
    <dl class="totals" aria-live="polite">
      <div class="totals__row">
        <dt>Expected cash</dt>
        <dd>${formatCentavos(expected)}</dd>
      </div>
      <div class="totals__row">
        <dt>Counted cash</dt>
        <dd data-counted>₱0.00</dd>
      </div>
      <div class="totals__row totals__row--grand">
        <dt>Variance</dt>
        <dd data-variance>${formatCentavos(-expected)}</dd>
      </div>
    </dl>
    <app-form-field
      label="Note"
      hint="${byOther ? 'Required: why you are closing this shift.' : 'Required when the variance is over the limit.'}"
    >
      <textarea class="textarea" name="note" rows="2" maxlength="500"></textarea>
    </app-form-field>`;

  /** @param {HTMLFormElement} form */
  const readCounts = (form) => {
    /** @type {Record<number, number>} */
    const counts = {};
    /** @type {number[]} */
    const bad = [];
    for (const d of DENOMINATIONS) {
      const text = field(form, `d-${d}`);
      const n = text === '' ? 0 : /^\d+$/.test(text) ? Number(text) : NaN;
      if (!Number.isInteger(n) || n > MAX_COUNT) bad.push(d);
      else counts[d] = n;
    }
    return { counts, bad };
  };

  let authorizationId = /** @type {string | null} */ (null);
  return posDialog({
    heading: 'Close shift',
    size: 'md',
    fields,
    submitLabel: 'Close shift',
    onOpen(form) {
      form.addEventListener('input', () => {
        const { counts } = readCounts(form);
        for (const d of DENOMINATIONS) {
          const cell = form.querySelector(`[data-line="${d}"]`);
          if (cell) cell.textContent = formatCentavos(d * (counts[d] ?? 0));
        }
        const counted = countTotal(counts);
        /** @type {HTMLElement} */ (form.querySelector('[data-counted]')).textContent = formatCentavos(counted);
        const variance = /** @type {HTMLElement} */ (form.querySelector('[data-variance]'));
        variance.textContent = formatCentavos(counted - expected);
        variance.classList.toggle('pos-variance--over', counted !== expected);
      });
    },
    async submit(form, ui) {
      const { counts, bad } = readCounts(form);
      if (bad.length > 0) {
        ui.fieldError(`d-${bad[0]}`, `Enter a whole number from 0 to ${MAX_COUNT}.`);
        ui.alert(`Check the count of ${denominationLabel(bad[0])}: enter a whole number from 0 to ${MAX_COUNT}.`);
        return undefined;
      }
      const note = field(form, 'note');
      if (byOther && note === '') {
        ui.fieldError('note', "Give a reason for closing another cashier's shift.");
        return undefined;
      }
      const send = () =>
        api.post(
          `/pos/shifts/${encodeURIComponent(shift.id)}/close`,
          {
            counts: DENOMINATIONS.map((d) => ({ denomination_centavos: d, count: counts[d] ?? 0 })),
            note: note === '' ? null : note,
            authorization_id: authorizationId,
          },
          { idempotencyKey: newIdempotencyKey() },
        );
      try {
        return (await send()).data;
      } catch (error) {
        if (
          !(error instanceof ApiError) ||
          error.code !== 'VARIANCE_NEEDS_AUTHORIZATION' ||
          !error.errors.authorization_id
        ) {
          throw error;
        }
        const id = await requestSupervisor(api, { action: 'variance', shiftId: shift.id });
        if (!id) {
          ui.alert('The variance is over the limit: a supervisor must approve it.');
          return undefined;
        }
        authorizationId = id;
        return (await send()).data;
      }
    },
  });
}
