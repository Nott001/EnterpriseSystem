// @ts-check
/**
 * The shared report frame (spec 11 §4): a date range (presets or custom), filters, Export CSV and Print, an optional
 * chart and a server-side table (`layout="scroll"`) whose sticky footer shows `meta.totals`, the sums over every
 * matching row. Sorting and paging re-query the server.
 */
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import { PRESETS, daysIn, presetRange } from './date-presets.js';
import { manilaToday } from './deps.js';
import { openExportDialog } from './export-dialog.js';
import { errorText, formAlert, icon, showAlert } from './shared.js';

/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-data-table.js').Column} Column */

/**
 * @typedef {object} FilterDef
 * @property {string} name The `filter[name]` key.
 * @property {string} label
 * @property {Array<[string, string]>} [options] A select's [value, label] pairs; omitted → a text input.
 * @property {boolean} [allowAny] Whether the select starts with an "Any" choice (default true).
 */

/**
 * @typedef {object} ReportConfig
 * @property {string} title Table caption and export heading.
 * @property {string} endpoint e.g. `/reports/sales/daily`.
 * @property {Column[]} columns
 * @property {FilterDef[]} [filters]
 * @property {boolean} [ranged] Whether the report takes a date range (default true).
 * @property {string} [defaultPreset] Default `today`.
 * @property {Record<string, string>} [params] Fixed top-level parameters, e.g. `{ run_id }`.
 * @property {Record<string, string>} [fixedFilter] Filters always sent with the query but not to the export, whose
 *   key already implies them (e.g. `{ view: 'lines' }` for `sales.discount-lines`).
 * @property {string} [sort] Initial sort, e.g. `-net_centavos`.
 * @property {(rows: Record<string, any>[], meta: Record<string, any>) => Node | null} [chart]
 * @property {string} [exportKey] e.g. `sales.daily`; no key → no export buttons.
 * @property {Pick<import('./export-dialog.js').ExportOptions, 'sensitive' | 'defaultColumns'>} [exportOptions]
 * @property {(rows: Record<string, any>[], meta: Record<string, any>) => void} [onData]
 */

/**
 * Renders a report into `container` and loads its first page.
 * @param {HTMLElement} container
 * @param {import('./deps.js').ReportsDeps} deps
 * @param {ReportConfig} config
 */
export async function renderReport(container, deps, config) {
  const { ranged = true, filters = [] } = config;
  const today = (deps.today ?? manilaToday)();
  const preset = config.defaultPreset ?? 'today';
  const start = presetRange(preset, today);
  const id = `r${Math.random().toString(36).slice(2, 8)}`;

  const fragment = html`<div class="report" data-report>
    <div class="report-filters no-print">
      ${
        ranged
          ? html`<app-form-field label="Period">
                <select class="select" name="preset">
                  ${Object.entries(PRESETS).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
                </select>
              </app-form-field>
              <app-form-field label="From" data-custom hidden>
                <input class="input" type="date" name="from" value="${start.from}" />
              </app-form-field>
              <app-form-field label="To" data-custom hidden>
                <input class="input" type="date" name="to" value="${start.to}" />
              </app-form-field>`
          : null
      }
      ${filters.map((f) =>
        f.options
          ? html`<app-form-field label="${f.label}">
              <select class="select" name="filter:${f.name}">
                ${f.allowAny === false ? null : html`<option value="">Any</option>`}
                ${f.options.map(([v, l]) => html`<option value="${v}">${l}</option>`)}
              </select>
            </app-form-field>`
          : html`<app-form-field label="${f.label}">
              <input class="input" name="filter:${f.name}" maxlength="100" autocomplete="off" />
            </app-form-field>`,
      )}
      ${
        config.exportKey
          ? html`<div class="report-actions">
              <button type="button" class="btn btn--neutral" data-export="csv">
                ${icon('i-download')}<span>Export CSV</span>
              </button>
              <button type="button" class="btn btn--neutral" data-export="pdf">
                ${icon('i-receipt')}<span>Print</span>
              </button>
            </div>`
          : null
      }
    </div>
    <p class="text-muted report-range" role="status" data-range></p>
    ${formAlert()}
    <div class="report-chart-wrap" data-chart hidden></div>
    <app-data-table layout="scroll" caption="${config.title}" caption-hidden id="${id}"></app-data-table>
  </div>`;
  const root = /** @type {HTMLElement} */ (fragment.firstElementChild);
  const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
  const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
  const rangeText = /** @type {HTMLElement} */ (fragment.querySelector('[data-range]'));
  const chart = /** @type {HTMLElement} */ (fragment.querySelector('[data-chart]'));
  const presetSelect = /** @type {HTMLSelectElement | null} */ (root.querySelector('[name="preset"]'));
  if (presetSelect) presetSelect.value = preset;
  /** @param {string} name */
  const input = (name) =>
    /** @type {HTMLInputElement | HTMLSelectElement | null} */ (root.querySelector(`[name="${name}"]`));

  // The first column reads "Total" in the footer row.
  /** @type {Record<string, any> | null} */
  let footer = null;
  const [first, ...rest] = config.columns;
  table.columns = first
    ? [
        { ...first, format: (v, r) => (r === footer ? 'Total' : first.format ? first.format(v, r) : String(v ?? '')) },
        ...rest,
      ]
    : [];

  const state = { page: 1, size: 25, sort: config.sort ?? '' };
  let generation = 0;

  /** The current filters as `filter[...]` values, or an error message. */
  const currentFilter = () => {
    /** @type {Record<string, string>} */
    const filter = {};
    if (ranged) {
      const p = input('preset')?.value ?? preset;
      if (p === 'custom') {
        const from = input('from')?.value ?? '';
        const to = input('to')?.value ?? '';
        if (!from || !to) return { error: 'Choose both dates.' };
        if (from > to) return { error: 'The start date is after the end date.' };
        if (daysIn(from, to) > 366) return { error: 'Choose at most 366 days.' };
        Object.assign(filter, { from, to });
      } else {
        filter.preset = p;
      }
    }
    for (const f of filters) {
      const value = input(`filter:${f.name}`)?.value.trim() ?? '';
      if (value) filter[f.name] = value;
    }
    return { filter };
  };

  const load = async () => {
    const mine = ++generation;
    const { filter, error } = currentFilter();
    if (error || !filter) {
      showAlert(alert, error ?? '');
      return;
    }
    showAlert(alert, '');
    table.loading = true;
    try {
      const result = await deps.api.get(config.endpoint, {
        query: {
          ...(config.params ?? {}),
          ...(Object.keys(filter).length || config.fixedFilter
            ? { filter: { ...filter, ...(config.fixedFilter ?? {}) } }
            : {}),
          ...(state.sort ? { sort: state.sort } : {}),
          page: { number: state.page, size: state.size },
        },
      });
      if (mine !== generation) return;
      const rows = result.data ?? [];
      const meta = result.meta ?? {};
      footer =
        first && rows.length > 0 && meta.totals && Object.keys(meta.totals).length > 0
          ? { ...meta.totals, [first.key]: 'Total' }
          : null;
      table.rows = rows;
      table.footer = footer;
      table.total = meta.page?.total ?? rows.length;
      table.page = state.page;
      table.size = state.size;
      table.sort = state.sort;
      table.loading = false;
      rangeText.textContent = meta.range ? `${meta.range.from} to ${meta.range.to} (Manila business days)` : '';
      const drawn = config.chart ? config.chart(rows, meta) : null;
      chart.replaceChildren(...(drawn ? [drawn] : []));
      chart.hidden = !drawn;
      config.onData?.(rows, meta);
    } catch (e) {
      if (mine !== generation) return;
      table.rows = [];
      table.footer = null;
      table.loading = false;
      showAlert(alert, errorText(e));
    }
  };

  const reset = () => {
    state.page = 1;
    void load();
  };
  root.querySelector('[name="preset"]')?.addEventListener('change', () => {
    const custom = input('preset')?.value === 'custom';
    for (const field of root.querySelectorAll('[data-custom]')) /** @type {HTMLElement} */ (field).hidden = !custom;
    reset();
  });
  for (const name of ['from', 'to', ...filters.map((f) => `filter:${f.name}`)]) {
    input(name)?.addEventListener('change', reset);
  }
  table.addEventListener('app-table-query', (event) => {
    const { page, size, sort } = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event)
      .detail;
    Object.assign(state, { page, size, sort: sort ?? state.sort });
    void load();
  });
  for (const button of root.querySelectorAll('[data-export]')) {
    button.addEventListener('click', () => {
      const { filter, error } = currentFilter();
      if (error || !filter || !config.exportKey) {
        showAlert(alert, error ?? '');
        return;
      }
      void openExportDialog({
        deps,
        report: config.exportKey,
        title: config.title,
        format: /** @type {'csv' | 'pdf'} */ (button.getAttribute('data-export')),
        params: { ...(config.params ?? {}), filter, ...(state.sort ? { sort: state.sort } : {}) },
        ...(config.exportOptions ?? {}),
      });
    });
  }

  container.append(fragment);
  await load();
  return { reload: load, table };
}
