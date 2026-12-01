// @ts-check
/**
 * /pos-admin/discounts — discount types (spec 08 §3.4). Code, name, kind, rate, reference capture and
 * status, plus how many profiles allow each. With `catalog.manage`: add and edit. Code and kind are fixed
 * once created. A rate change reaches terminals with each profile's next publish, because the snapshot
 * carries the rate; the page says so.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/pos-admin.css';
import { posAdminDeps } from './deps.js';
import {
  activeTag,
  DISCOUNT_KINDS,
  errorText,
  formAlert,
  formDialog,
  MANAGE,
  pageHead,
  parsePercent,
  percentText,
  showAlert,
  valueOf,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('./deps.js').PosAdminDeps} PosAdminDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/**
 * @param {PosAdminDeps} deps
 * @param {any | null} row
 */
function discountDialog(deps, row) {
  const editing = row !== null;
  const fields = html`${
      editing
        ? null
        : html`<app-form-field label="Code" hint="Capital letters, digits and _. It cannot be changed later." required>
            <input
              class="input"
              name="code"
              maxlength="32"
              autocomplete="off"
              autocapitalize="characters"
              spellcheck="false"
            />
          </app-form-field>`
    }
    <app-form-field label="Name" required>
      <input class="input" name="name" maxlength="64" autocomplete="off" />
    </app-form-field>
    ${
      editing
        ? null
        : html`<app-form-field label="Kind" hint="It cannot be changed later." required>
            <select class="select" name="kind">
              ${Object.entries(DISCOUNT_KINDS).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
            </select>
          </app-form-field>`
    }
    <app-form-field label="Rate (%)" hint="0 to 100, for example 30 or 12.5." required>
      <input class="input" name="rate_ppm" inputmode="decimal" autocomplete="off" maxlength="8" />
    </app-form-field>
    <label class="check-line"
      ><input type="checkbox" name="requires_reference" /> Ask for an ID or reference number at the sale</label
    >
    <label class="check-line"><input type="checkbox" name="active" /> Active</label>
    ${editing ? html`<p class="alert alert--info">A new rate reaches terminals when each profile that allows this discount is published again.</p>` : null}`;

  return formDialog({
    heading: editing ? `Edit ${row.name}` : 'Add discount type',
    fields,
    onOpen: (form) => {
      /** @type {HTMLInputElement} */ (form.elements.namedItem('name')).value = row?.name ?? '';
      /** @type {HTMLInputElement} */ (form.elements.namedItem('rate_ppm')).value = row
        ? percentText(row.rate_ppm).replace('%', '')
        : '';
      /** @type {HTMLInputElement} */ (form.elements.namedItem('requires_reference')).checked = Boolean(
        row?.requires_reference,
      );
      /** @type {HTMLInputElement} */ (form.elements.namedItem('active')).checked = row ? Boolean(row.active) : true;
    },
    collect: (form) => {
      /** @type {Record<string, string>} */
      const errors = {};
      const code = editing ? '' : valueOf(form, 'code').toUpperCase();
      const name = valueOf(form, 'name');
      const rate = parsePercent(valueOf(form, 'rate_ppm'));
      if (!editing && !/^[A-Z][A-Z0-9_]{0,31}$/.test(code))
        errors.code = 'Start with a capital letter; use capital letters, digits and _.';
      if (!name) errors.name = 'Enter a name.';
      if (rate === null) errors.rate_ppm = 'Enter a percentage from 0 to 100.';
      if (Object.keys(errors).length) return { errors };
      const requires = /** @type {HTMLInputElement} */ (form.elements.namedItem('requires_reference')).checked;
      const active = /** @type {HTMLInputElement} */ (form.elements.namedItem('active')).checked;
      /** @type {Record<string, unknown>} */
      const body = editing ? {} : { code, kind: valueOf(form, 'kind') };
      if (!editing || name !== row.name) body.name = name;
      if (!editing || rate !== row.rate_ppm) body.rate_ppm = rate;
      if (!editing || requires !== row.requires_reference) body.requires_reference = requires;
      if (!editing || active !== row.active) body.active = active;
      return editing && Object.keys(body).length === 0 ? null : { body };
    },
    save: async (body) =>
      editing
        ? (await deps.api.patch(`/catalog/discount-types/${row.id}`, body, { ifMatch: row.etag })).data
        : (await deps.api.post('/catalog/discount-types', body)).data,
  });
}

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createDiscountsPage(getDeps = posAdminDeps) {
  return {
    title: 'Discount types',
    permission: 'catalog.read',
    async render(container) {
      const deps = getDeps();
      const manage = deps.session.can(MANAGE);
      const fragment = html`${pageHead(
          'Discount types',
          manage
            ? html`<button type="button" class="btn btn--primary" data-add>
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
                <span>Add discount type</span>
              </button>`
            : null,
        )}
        <p class="text-muted">
          Each profile chooses which of these its cashiers may apply. Terminals use the rate in the profile's published
          version.
        </p>
        ${formAlert()}
        <app-data-table caption="Discount types" caption-hidden></app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      /** @type {any[]} */
      let rows = [];
      table.columns = [
        { key: 'name', label: 'Name', card: 'title' },
        { key: 'code', label: 'Code' },
        { key: 'kind', label: 'Kind', format: (k) => DISCOUNT_KINDS[k] ?? k },
        { key: 'rate_ppm', label: 'Rate', align: 'end', format: (r) => percentText(r) },
        { key: 'requires_reference', label: 'Reference', format: (r) => (r ? 'Required' : 'No') },
        { key: 'profile_count', label: 'Profiles', align: 'end' },
        { key: 'active', label: 'Status', format: (a) => activeTag(Boolean(a)), card: 'tag' },
        ...(manage
          ? [
              {
                key: 'id',
                label: 'Actions',
                format: (/** @type {any} */ _v, /** @type {any} */ row) =>
                  html`<button type="button" class="btn btn--ghost btn--sm" data-edit="${row.id}">
                    Edit<span class="visually-hidden">${` ${row.name}`}</span>
                  </button>`,
              },
            ]
          : []),
      ];
      table.loading = true;
      container.replaceChildren(fragment);

      const load = async () => {
        try {
          rows = (await deps.api.get('/catalog/discount-types')).data ?? [];
          table.rows = rows;
          table.total = rows.length;
          table.loading = false;
        } catch (error) {
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };
      /** @param {any | null} row */
      const edit = async (row) => {
        const saved = await discountDialog(deps, row);
        if (!saved) return;
        toast.show({ message: `${saved.name} saved.`, tone: 'success' });
        announce(`${saved.name} saved.`);
        await load();
      };
      container.querySelector('[data-add]')?.addEventListener('click', () => void edit(null));
      table.addEventListener('click', (event) => {
        const id = /** @type {HTMLElement} */ (event.target).closest('[data-edit]')?.getAttribute('data-edit');
        const row = rows.find((r) => r.id === id);
        if (row) void edit(row);
      });
      await load();
    },
  };
}

export default createDiscountsPage();
