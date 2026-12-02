// @ts-check
/**
 * A report whose rows depend on a required choice (a pay run, an employee, a month or a year): a bar of controls
 * above the report; changing one re-renders the report with the new top-level parameters.
 */
import { html } from '../../core/html.js';
import '../../components/app-form-field.js';
import { renderReport } from './report-scaffold.js';

/**
 * @typedef {object} ParamDef
 * @property {string} name The query parameter, e.g. `run_id`.
 * @property {string} label
 * @property {Array<[string, string]>} [options] A select; omitted → an input.
 * @property {string} [type] The input's type, e.g. `month`; default `text`.
 * @property {string} [value] Initial value.
 * @property {string} [empty] Shown instead of the report while no value is chosen.
 */

/**
 * @param {HTMLElement} panel
 * @param {import('./deps.js').ReportsDeps} deps
 * @param {ParamDef[]} defs
 * @param {(params: Record<string, string>) => import('./report-scaffold.js').ReportConfig} configFor
 */
export async function renderWithParams(panel, deps, defs, configFor) {
  const bar = html`<div class="report-filters no-print" data-params>
    ${defs.map((d) =>
      d.options
        ? html`<app-form-field label="${d.label}" required>
            <select class="select" name="param:${d.name}">
              ${d.options.map(([v, l]) => html`<option value="${v}">${l}</option>`)}
            </select>
          </app-form-field>`
        : html`<app-form-field label="${d.label}" required>
            <input class="input" type="${d.type ?? 'text'}" name="param:${d.name}" value="${d.value ?? ''}" />
          </app-form-field>`,
    )}
  </div>`;
  const body = document.createElement('div');
  panel.replaceChildren(bar, body);
  /** @param {string} name */
  const control = (name) =>
    /** @type {HTMLInputElement | HTMLSelectElement} */ (panel.querySelector(`[name="param:${name}"]`));
  for (const d of defs) if (d.value !== undefined) control(d.name).value = d.value;

  const draw = async () => {
    /** @type {Record<string, string>} */
    const params = {};
    for (const d of defs) {
      const v = control(d.name).value.trim();
      if (!v) {
        body.replaceChildren(
          html`<p class="text-muted" role="status">${d.empty ?? `Choose a ${d.label.toLowerCase()}.`}</p>`,
        );
        return;
      }
      params[d.name] = v;
    }
    body.replaceChildren();
    await renderReport(body, deps, configFor(params));
  };
  for (const d of defs) control(d.name).addEventListener('change', () => void draw());
  await draw();
}
