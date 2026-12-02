// @ts-check
/**
 * `pickDiscount({ line, types, taxMode })`: the discount dialog for one cart line (spec 09 §2 step 6).
 *
 * Lists the active discount types the line can take, plus "No discount", as radio buttons; a type that
 * requires a reference (Senior or PWD ID) asks for it. "Apply to every eligible line" covers the whole sale.
 * Resolves `{ discount, reference, all }` (discount null to clear), or null when cancelled.
 */
import { html } from '../../core/html.js';
import { formatPpm } from '../../core/rate.js';
import { usableDiscounts } from '../../modules/sales/register-model.js';
import { field, posDialog } from './pos-dialog.js';

/** @typedef {import('../../modules/sales/calc/sale-calculator.js').LineDiscount} LineDiscount */
/** @typedef {{ discount: LineDiscount | null, reference: string | null, all: boolean }} DiscountChoice */

/**
 * @param {{ line: import('../../modules/sales/cart-store.js').CartLine, types: any[], taxMode: string }} options
 * @returns {Promise<DiscountChoice | null>}
 */
export function pickDiscount({ line, types, taxMode }) {
  const usable = usableDiscounts(types, line, taxMode);
  const current = line.discount?.code ?? '';
  const fields = html`<fieldset class="stack stack--sm">
      <legend>Discount for ${line.name}</legend>
      <label class="pos-option"><input type="radio" name="code" value="" /> No discount</label>
      ${usable.map(
        (d) =>
          html`<label class="pos-option">
            <input type="radio" name="code" value="${d.code}" data-requires="${d.requires_reference ? '1' : ''}" />
            ${d.name} (${formatPpm(d.rate_ppm)})
          </label>`,
      )}
    </fieldset>
    <app-form-field
      label="ID or reference number"
      hint="Required for this discount; shown masked on the receipt."
      data-reference
      hidden
    >
      <input class="input" name="reference" maxlength="40" autocomplete="off" spellcheck="false" />
    </app-form-field>
    <label class="pos-option"><input type="checkbox" name="all" /> Apply to every eligible line</label>`;

  return posDialog({
    heading: 'Discount',
    size: 'sm',
    fields,
    submitLabel: 'Apply',
    onOpen(form) {
      const radios = /** @type {HTMLInputElement[]} */ ([...form.querySelectorAll('input[name="code"]')]);
      for (const r of radios) r.checked = r.value === current;
      const reference = /** @type {HTMLElement} */ (form.querySelector('[data-reference]'));
      const sync = () => {
        const chosen = radios.find((r) => r.checked);
        reference.hidden = !chosen?.dataset.requires;
      };
      for (const r of radios) r.addEventListener('change', sync);
      if (line.reference) /** @type {HTMLInputElement} */ (form.elements.namedItem('reference')).value = line.reference;
      sync();
    },
    submit(form, ui) {
      const code =
        /** @type {HTMLInputElement | null} */ (form.querySelector('input[name="code"]:checked'))?.value ?? '';
      const all = /** @type {HTMLInputElement} */ (form.elements.namedItem('all')).checked;
      if (code === '') return { discount: null, reference: null, all };
      const type = usable.find((d) => d.code === code);
      if (!type) return undefined;
      const reference = field(form, 'reference');
      if (type.requires_reference && reference === '') {
        ui.fieldError('reference', `Enter the ID or reference number for ${type.name}.`);
        return undefined;
      }
      /** @type {LineDiscount} */
      const discount = {
        code: type.code,
        kind: type.kind,
        rate_ppm: type.rate_ppm,
        requires_reference: Boolean(type.requires_reference),
      };
      return { discount, reference: type.requires_reference ? reference : null, all };
    },
  });
}
