// @ts-check
/**
 * One masked sensitive field with an optional Reveal button (ADR 028 items 2–4). Reveal posts the
 * field to `/employees/{id}/reveal`; the API client handles step-up re-auth. The value stays shown
 * until the page is left; it is never cached elsewhere.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import { errorText, maskedText } from './shared.js';

/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */

/**
 * @param {{ deps: PeopleDeps, employeeId: string, field: string, label: string, masked: { set: boolean, hint: string | null } | undefined, revealable: boolean, format?: (value: unknown) => string }} options
 * @returns {DocumentFragment}
 */
export function revealField({ deps, employeeId, field, label, masked, revealable, format = (v) => String(v ?? '') }) {
  const canReveal = revealable && Boolean(masked?.set);
  const fragment = html`<span class="reveal">
    <span class="reveal__value num" data-value>${maskedText(masked)}</span>
    ${
      canReveal
        ? html`<button type="button" class="btn btn--ghost btn--sm" data-reveal aria-label="${`Reveal ${label}`}">
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-eye"></use></svg>
            <span>Reveal</span>
          </button>`
        : null
    }
    <span class="field__error" role="alert" data-reveal-error hidden></span>
  </span>`;

  const value = /** @type {HTMLElement} */ (fragment.querySelector('[data-value]'));
  const error = /** @type {HTMLElement} */ (fragment.querySelector('[data-reveal-error]'));
  const button = /** @type {HTMLButtonElement | null} */ (fragment.querySelector('[data-reveal]'));
  button?.addEventListener('click', async () => {
    error.hidden = true;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const result = await deps.api.post(`/employees/${encodeURIComponent(employeeId)}/reveal`, { fields: [field] });
      value.textContent = format(result.data?.[field]);
      value.classList.add('reveal__value--shown');
      button.remove();
      announce(`${label} shown.`);
    } catch (e) {
      error.textContent = errorText(e);
      error.hidden = false;
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  });
  return fragment;
}
