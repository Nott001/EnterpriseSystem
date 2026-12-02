// @ts-check
/**
 * `pickModifiers(item)`: the modifier dialog shown before a product with modifier groups goes into the cart
 * (spec 09 §2 step 5). One fieldset per group: radio buttons when exactly one must be chosen, else checkboxes;
 * each group's minimum and maximum are checked before adding. Resolves the chosen CartModifier[] or null.
 */
import { html } from '../../core/html.js';
import { formatCentavos } from '../../core/money.js';
import { modifierProblem } from '../../modules/sales/register-model.js';
import { posDialog } from './pos-dialog.js';

/** @typedef {import('../../modules/sales/cart-store.js').CartModifier} CartModifier */

/** @param {any} group */
function rule(group) {
  const min = Number(group.min_select) || 0;
  const max = Number(group.max_select) || 0;
  if (min === max) return `Choose ${min}.`;
  if (min === 0) return max > 0 ? `Optional, up to ${max}.` : 'Optional.';
  return max > 0 ? `Choose ${min} to ${max}.` : `Choose at least ${min}.`;
}

/**
 * @param {any} item A snapshot page item with `modifier_groups`.
 * @returns {Promise<CartModifier[] | null>}
 */
export function pickModifiers(item) {
  const groups = item.modifier_groups ?? [];
  const fields = html`${groups.map((/** @type {any} */ g) => {
    const single = Number(g.min_select) === 1 && Number(g.max_select) === 1;
    return html`<fieldset class="stack stack--sm">
      <legend>${g.name} <span class="text-muted">${rule(g)}</span></legend>
      ${(g.options ?? []).map(
        (/** @type {any} */ o) =>
          html`<label class="pos-option">
            <input type="${single ? 'radio' : 'checkbox'}" name="${`g-${g.id}`}" value="${o.id}" />
            ${o.name}${o.price_delta_centavos ? ` +${formatCentavos(o.price_delta_centavos)}` : ''}
          </label>`,
      )}
    </fieldset>`;
  })}`;

  return posDialog({
    heading: item.name,
    size: 'sm',
    fields,
    submitLabel: 'Add to sale',
    submit(form, ui) {
      const chosen = /** @type {HTMLInputElement[]} */ ([...form.querySelectorAll('input:checked')]).map(
        (i) => i.value,
      );
      const problem = modifierProblem(groups, chosen);
      if (problem) {
        ui.alert(problem);
        return undefined;
      }
      /** @type {CartModifier[]} */
      const modifiers = [];
      for (const g of groups) {
        for (const o of g.options ?? []) {
          if (chosen.includes(o.id))
            modifiers.push({ optionId: o.id, name: o.name, deltaCentavos: o.price_delta_centavos });
        }
      }
      return modifiers;
    },
  });
}
